<?php

use App\Noyau\Enums\Role;
use App\Noyau\Services\Format;
use App\Noyau\Services\Navigation;
use App\Sejours\Models\Reservation;
use App\Sejours\Services\ReservationService;
use Carbon\CarbonImmutable;

it('donne au gérant une vue d’ensemble réelle et protège les données professionnelles', function () {
    $gerant = creerUtilisateur(Role::Gerant);
    $r = creerResidence($gerant, ['nom' => 'Mon Hôtel AV04', 'categorie' => 'hotel']);
    creerResidence($gerant, ['nom' => 'Mon brouillon AV04', 'statut_verification' => 'en_attente']);
    $u = creerUnite($r);
    $u->update(['nom' => 'Chambre propriétaire AV04']);
    $autre = creerLogement(15000, null, ['nom' => 'Hôtel voisin privé AV04']);
    $autre->update(['nom' => 'Chambre voisine privée AV04']);
    $date = prochainVendredi();
    insererReservationSql($u, $date->toDateString(), $date->addDay()->toDateString());
    insererReservationSql($autre, $date->toDateString(), $date->addDay()->toDateString(), ['montant_total' => 73000, 'acompte' => 73000, 'solde' => 0]);

    $this->actingAs($gerant)->get(route('gerant.tableau'))->assertOk()
        ->assertSee('Vue d’ensemble')->assertSee('Une marque de C.E.T SARL')
        ->assertSee('1 publié(s) sur AVELIS')->assertSee('Chambre propriétaire AV04')
        ->assertSee(Format::fcfa(30000))->assertDontSee(Format::fcfa(73000))
        ->assertDontSee('Chambre voisine privée AV04')->assertDontSee('Hôtel voisin privé AV04');
    $this->get(route('gerant.residences'))->assertOk()->assertSee('Mon Hôtel AV04')->assertSee('Hôtel')
        ->assertSee('Mon brouillon AV04')->assertDontSee('Hôtel voisin privé AV04');
});

it('interdit la vue d’ensemble au personnel et aux clients tout en conservant le calendrier du personnel', function () {
    $this->get(route('gerant.tableau'))->assertRedirect(route('connexion'));
    foreach ([Role::Client, Role::Personnel, Role::Admin] as $role) {
        $u = creerUtilisateur($role);
        $this->actingAs($u)->get(route('gerant.tableau'))->assertForbidden();
    }
    $personnel = creerUtilisateur(Role::Personnel);
    $this->actingAs($personnel)->get(route('gerant.calendrier'))->assertOk()->assertDontSee('Vue d’ensemble');
    expect(array_column(Navigation::gerant($personnel), 'route'))->not->toContain('gerant.tableau', 'gerant.argent');
});

it('présente une vue vide honnête au nouveau partenaire', function () {
    $this->actingAs(creerUtilisateur(Role::Gerant))->get(route('gerant.tableau'))->assertOk()
        ->assertSee('Aucune réservation pour le moment.')->assertSee('Ajouter un établissement')
        ->assertSee('0 publié(s) sur AVELIS');
    expect(Reservation::count())->toBe(0);
});

it('présente un seul dossier multi-unités dans les réservations et les arrivées et dans le calendrier de chaque chambre', function () {
    configurerGeniusPay();
    $gerant = creerUtilisateur(Role::Gerant);
    $r = creerResidence($gerant, ['nom' => 'Hôtel des tests AV04', 'categorie' => 'hotel']);
    $a = creerUnite($r);
    $b = creerUnite($r);
    $a->update(['nom' => 'Chambre A AV04']);
    $b->update(['nom' => 'Chambre B AV04']);
    $a->tarifs()->create(['type_periode' => 'standard', 'prix_nuit' => 18000]);
    $b->tarifs()->create(['type_periode' => 'standard', 'prix_nuit' => 22000]);
    $date = CarbonImmutable::today();
    $resa = app(ReservationService::class)->garderDatesGroupe(creerUtilisateur(Role::Client), [$a->id, $b->id], $date, $date->addDays(2), 4);
    payerEtConfirmer($this, fauxGeniusPay(), $resa);

    $this->actingAs($gerant)->get(route('gerant.tableau'))->assertOk()->assertSee(Format::fcfa(80000))
        ->assertSee('Chambre A AV04 · Chambre B AV04')->assertDontSee(Format::fcfa(160000));
    $this->get(route('gerant.reservations'))->assertOk()->assertSee('À venir (1)')->assertSee('Chambre A AV04 · Chambre B AV04');
    $this->get(route('gerant.arrivees', ['residenceId' => $r->id, 'jour' => $date->toDateString()]))
        ->assertOk()->assertSee('Chambre A AV04 · Chambre B AV04');
    foreach ([$a, $b] as $u) {
        $this->get(route('gerant.calendrier', ['residenceId' => $r->id, 'uniteId' => $u->id, 'mois' => $date->format('Y-m')]))
            ->assertOk()->assertSee('Dossier groupé #'.$resa->id)->assertSee('Chambre A AV04 · Chambre B AV04');
    }
    expect(Reservation::count())->toBe(1);
});
