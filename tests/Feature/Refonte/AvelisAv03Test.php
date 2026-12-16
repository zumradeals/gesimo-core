<?php

use App\Noyau\Enums\Role;
use App\Noyau\Services\Format;
use App\Sejours\Livewire\Etablissement;
use App\Sejours\Livewire\Recapitulatif;
use App\Sejours\Models\Reservation;
use App\Sejours\Models\Residence;
use Livewire\Livewire;

function hebergementAv03(): array
{
    $a = creerLogement(18000, null, ['categorie' => 'hotel']);
    $a->update(['nom' => 'Chambre Jardin AV03']);
    $b = $a->residence->unites()->create(['nom' => 'Chambre Lagune AV03', 'type' => 'chambre', 'capacite' => 2]);
    $b->tarifs()->create(['type_periode' => 'standard', 'prix_nuit' => 22000]);

    return [$a, $b];
}

it('présente la marque CET et les six catégories sans inventer des offres', function () {
    $page = $this->get(route('accueil'))->assertOk()->assertSee('Une marque de C.E.T SARL')
        ->assertSee('À chaque envie, son hébergement.')->assertSee('Les prochaines adresses se préparent.');
    foreach (Residence::CATEGORIES as $libelle) {
        $page->assertSee($libelle);
    }
    $page->assertDontSee('Les Jardins d’Azur');
});

it('n’expose pas la fiche d’un établissement non publié', function () {
    $r = creerResidence(null, ['statut_verification' => 'en_attente']);
    $this->get(route('etablissement', $r))->assertNotFound();
});

it('sélectionne deux chambres libres et transmet un dossier sans créer de réservation', function () {
    [$a, $b] = hebergementAv03();
    $date = prochainVendredi();
    $query = ['arrivee' => $date->toDateString(), 'depart' => $date->addDays(2)->toDateString(), 'personnes' => 4];
    Livewire::withQueryParams($query)->test(Etablissement::class, ['residence' => $a->residence])
        ->assertSee($a->nom)->assertSee($b->nom)->set('selection', [(string) $a->id, (string) $b->id])
        ->assertSee(Format::fcfa(80000))->call('continuer')
        ->assertRedirect(route('reserver', ['unite' => $a->id] + $query + ['unites' => [$a->id, $b->id]]));
    expect(Reservation::count())->toBe(0);
});

it('refuse une sélection injectée appartenant à un établissement différent', function () {
    [$a, $b] = hebergementAv03();
    $autre = creerLogement();
    $date = prochainVendredi();
    Livewire::withQueryParams(['arrivee' => $date->toDateString(), 'depart' => $date->addDays(2)->toDateString()])
        ->test(Etablissement::class, ['residence' => $a->residence])
        ->set('selection', [$a->id, $autre->id])->call('continuer')->assertHasErrors('selection');
    expect(Reservation::count())->toBe(0);
});

it('recalcule les prix des chambres au récapitulatif et rejette une sélection croisée', function () {
    [$a, $b] = hebergementAv03();
    $autre = creerLogement();
    $client = creerUtilisateur(Role::Client);
    $date = prochainVendredi();
    $query = ['arrivee' => $date->toDateString(), 'depart' => $date->addDays(2)->toDateString(), 'personnes' => 4];
    Livewire::actingAs($client)->withQueryParams($query + ['unites' => [$a->id, $b->id]])
        ->test(Recapitulatif::class, ['unite' => $a])
        ->assertSee($a->nom)->assertSee($b->nom)->assertSee(Format::fcfa(80000));
    Livewire::actingAs($client)->withQueryParams($query + ['unites' => [$a->id, $autre->id]])
        ->test(Recapitulatif::class, ['unite' => $a])->assertSee('La sélection d’hébergements n’est pas valide');
    expect(Reservation::count())->toBe(0);
});

it('crée un seul dossier multi-unités depuis le formulaire voyageur', function () {
    [$a, $b] = hebergementAv03();
    $client = creerUtilisateur(Role::Client);
    $date = prochainVendredi();
    Livewire::actingAs($client)->withQueryParams([
        'arrivee' => $date->toDateString(), 'depart' => $date->addDays(2)->toDateString(),
        'personnes' => 4, 'unites' => [$a->id, $b->id],
    ])->test(Recapitulatif::class, ['unite' => $a])
        ->set('nom', 'Voyageur AV03')->set('telephone', '0701020304')
        ->set('motif', 'vacances')->set('accord', true)->call('garder')->assertHasNoErrors();
    $reservation = Reservation::sole();
    expect($reservation->montant_total)->toBe(80000)
        ->and(array_column($reservation->details_unites, 'unite_id'))->toBe([$a->id, $b->id]);
    expect(\Illuminate\Support\Facades\DB::table('occupation_unite')->where('reservation_id', $reservation->id)->count())->toBe(2);
});
