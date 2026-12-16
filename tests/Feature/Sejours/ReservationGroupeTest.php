<?php

use App\Noyau\Enums\Role;
use App\Paiement\Services\AnnulationService;
use App\Paiement\Services\PaiementService;
use App\Sejours\Enums\StatutReservation;
use App\Sejours\Exceptions\ReservationImpossible;
use App\Sejours\Models\Reservation;
use App\Sejours\Services\Disponibilites;
use App\Sejours\Services\ReservationService;
use Illuminate\Support\Facades\DB;

function unitesGroupeAv02(): array
{
    $a = creerLogement(18000, null, ['categorie' => 'hotel']);
    $b = $a->residence->unites()->create(['nom' => 'Chambre 102', 'type' => 'chambre', 'capacite' => 2]);
    $b->tarifs()->create(['type_periode' => 'standard', 'prix_nuit' => 22000]);

    return [$a, $b];
}

it('calcule un dossier de deux unités, verrouille chaque unité et reprend le dossier identique', function () {
    [$a, $b] = unitesGroupeAv02();
    $client = creerUtilisateur(Role::Client);
    $date = prochainVendredi();
    $fin = $date->addDays(2);
    $service = app(ReservationService::class);
    $inventaire = app(Disponibilites::class)->inventaireEtablissement($a->residence, $date, $fin);
    expect($inventaire->get('chambre'))->toHaveCount(2)
        ->and($inventaire->get('chambre')->pluck('total')->all())->toBe([36000, 44000]);
    $r = $service->garderDatesGroupe($client, [$b->id, $a->id], $date, $fin, 4);

    expect($r->montant_total)->toBe(80000)
        ->and($r->acompte)->toBe(80000)
        ->and($r->premiereNuitGroupe())->toBe(40000)
        ->and(array_column($r->details_unites, 'unite_id'))->toBe([$a->id, $b->id])
        ->and(DB::table('occupation_unite')->where('reservation_id', $r->id)->count())->toBe(2)
        ->and(Reservation::pourUnite($b->id)->firstOrFail()->id)->toBe($r->id)
        ->and($service->garderDatesGroupe($client, [$a->id, $b->id], $date, $fin, 4)->id)->toBe($r->id)
        ->and(Reservation::count())->toBe(1);

    expect(fn () => $service->garderDates($client, $a, $date, $fin, 1))->toThrow(ReservationImpossible::class);
    expect(app(Disponibilites::class)->inventaireEtablissement($a->residence, $date, $fin)->isEmpty())->toBeTrue();
});

it('refuse le groupe entier si la deuxième unité est déjà occupée', function () {
    [$a, $b] = unitesGroupeAv02();
    $date = prochainVendredi();
    $fin = $date->addDays(2);
    insererReservationSql($b, $date->toDateString(), $fin->toDateString(), ['statut' => 'en_attente']);
    $client = creerUtilisateur(Role::Client);

    expect(fn () => app(ReservationService::class)->garderDatesGroupe($client, [$a->id, $b->id], $date, $fin, 2))->toThrow(ReservationImpossible::class)
        ->and(Reservation::count())->toBe(1)
        ->and(DB::table('reservation_unite')->count())->toBe(0)
        ->and(app(Disponibilites::class)->estLibre($a, $date, $fin))->toBeTrue();
});

it('refuse doublons, établissements différents, unités inactives et capacité insuffisante', function () {
    [$a, $b] = unitesGroupeAv02();
    $autre = creerLogement();
    $client = creerUtilisateur(Role::Client);
    $date = prochainVendredi();
    $fin = $date->addDays(2);
    $service = app(ReservationService::class);

    expect(fn () => $service->garderDatesGroupe($client, [$a->id, $a->id], $date, $fin, 2))->toThrow(ReservationImpossible::class);
    expect(fn () => $service->garderDatesGroupe($client, [$a->id, $autre->id], $date, $fin, 2))->toThrow(ReservationImpossible::class);
    expect(fn () => $service->garderDatesGroupe($client, [$a->id, $b->id], $date, $fin, 10))->toThrow(ReservationImpossible::class);
    $b->update(['active' => false]);
    expect(fn () => $service->garderDatesGroupe($client, [$a->id, $b->id], $date, $fin, 2))->toThrow(ReservationImpossible::class)
        ->and(Reservation::count())->toBe(0);
});

it('protège en base le détail et les liens et libère toutes les unités à expiration', function () {
    [$a, $b] = unitesGroupeAv02();
    $date = prochainVendredi();
    $service = app(ReservationService::class);
    $r = $service->garderDatesGroupe(creerUtilisateur(Role::Client), [$a->id, $b->id], $date, $date->addDay(), 2);

    expect(codeRefusBase(fn () => DB::table('reservation')->where('id', $r->id)->update(['details_unites' => null])))->toBe('23514')
        ->and(codeRefusBase(fn () => DB::table('reservation_unite')->where('reservation_id', $r->id)->where('unite_id', $b->id)->delete()))->toBe('23514')
        ->and(codeRefusBase(fn () => DB::table('reservation')->where('id', $r->id)->update(['date_depart' => $date->addDays(2)->toDateString()])))->toBe('23514');
    $r->update(['expire_le' => now()->subMinute()]);
    expect($service->expirerLesReservations())->toBe(1)
        ->and(DB::table('occupation_unite')->where('reservation_id', $r->id)->count())->toBe(0)
        ->and(DB::table('reservation_unite')->where('reservation_id', $r->id)->count())->toBe(2);
});

it('confirme un seul paiement simulé pour deux unités et rembourse sur la première nuit figée', function () {
    configurerGeniusPay();
    $faux = fauxGeniusPay();
    [$a, $b] = unitesGroupeAv02();
    $date = prochainVendredi();
    $r = app(ReservationService::class)->garderDatesGroupe(creerUtilisateur(Role::Client), [$a->id, $b->id], $date, $date->addDays(2), 4);
    $paiement = payerEtConfirmer($this, $faux, $r);
    expect($paiement->montant)->toBe(80000)
        ->and($faux->creations)->toHaveCount(1)
        ->and($r->fresh()->statut)->toBe(StatutReservation::Confirmee)
        ->and(DB::table('occupation_unite')->where('reservation_id', $r->id)->count())->toBe(2);

    $a->tarifs()->update(['prix_nuit' => 99000]);
    $b->tarifs()->update(['prix_nuit' => 99000]);
    $this->travelTo($date->setHour(9));
    $annulations = app(AnnulationService::class);
    $apercu = $annulations->apercu($r->fresh(), $r->client);
    expect($apercu['nuit'])->toBe(40000)->and($apercu['rembourse'])->toBe(40000);
    $annulations->annuler($r->fresh(), $r->client);
    expect($r->fresh()->statut)->toBe(StatutReservation::Annulee)
        ->and($faux->remboursements)->toHaveCount(1)
        ->and(DB::table('occupation_unite')->where('reservation_id', $r->id)->count())->toBe(0);
});

it('rembourse le paiement tardif du groupe si une seule unité a été reprise', function () {
    configurerGeniusPay();
    $faux = fauxGeniusPay();
    [$a, $b] = unitesGroupeAv02();
    $date = prochainVendredi();
    $fin = $date->addDays(2);
    $service = app(ReservationService::class);
    $r = $service->garderDatesGroupe(creerUtilisateur(Role::Client), [$a->id, $b->id], $date, $fin, 2);
    $p = app(PaiementService::class)->demarrer($r, $r->client);
    $r->update(['expire_le' => now()->subMinute()]);
    $service->expirerLesReservations();
    $autre = $service->garderDates(creerUtilisateur(Role::Client), $b, $date, $fin, 1);

    $faux->etats[$p->reference_geniuspay] = ['status' => 'completed', 'amount' => $p->montant];
    recevoirWebhook($this, 'payment.success', $p->reference_geniuspay, $p->montant)->assertOk();

    expect($r->fresh()->statut)->toBe(StatutReservation::Expiree)
        ->and($faux->remboursements)->toHaveCount(1)
        ->and(DB::table('occupation_unite')->where('reservation_id', $r->id)->count())->toBe(0)
        ->and(DB::table('occupation_unite')->where('reservation_id', $autre->id)->count())->toBe(1)
        ->and(app(Disponibilites::class)->estLibre($a, $date, $fin))->toBeTrue();
});

it('refuse en base un groupe forgé avec un total incohérent ou une unité répétée', function () {
    [$a, $b] = unitesGroupeAv02();
    $date = prochainVendredi();
    $lignes = [
        ['unite_id' => $a->id, 'nom' => $a->nom, 'montant_total' => 18000, 'premiere_nuit' => 18000],
        ['unite_id' => $b->id, 'nom' => $b->nom, 'montant_total' => 22000, 'premiere_nuit' => 22000],
    ];
    $options = ['statut' => 'en_attente', 'nombre_personnes' => 2];

    expect(codeRefusBase(fn () => insererReservationSql($a, $date->toDateString(), $date->addDay()->toDateString(),
        $options + ['details_unites' => json_encode($lignes)])))->toBe('23514');
    expect(codeRefusBase(fn () => insererReservationSql($a, $date->toDateString(), $date->addDay()->toDateString(),
        $options + ['montant_total' => 36000, 'solde' => 27000, 'details_unites' => json_encode([$lignes[0], $lignes[0]])])))->toBe('23514')
        ->and(Reservation::count())->toBe(0)
        ->and(DB::table('occupation_unite')->count())->toBe(0);
});
