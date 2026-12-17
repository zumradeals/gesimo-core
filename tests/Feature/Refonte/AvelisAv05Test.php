<?php

use App\Noyau\Enums\Role;
use App\Sejours\Livewire\Admin\ListeVerifications;
use App\Sejours\Models\Reservation;
use App\Sejours\Services\ReservationService;
use Livewire\Livewire;

it('présente la marque institutionnelle et des indicateurs de catalogue réels', function () {
    $gerant = creerUtilisateur(Role::Gerant);
    $hotel = creerResidence($gerant, ['nom' => 'Hôtel publié AV05', 'categorie' => 'hotel']);
    $villa = creerResidence($gerant, ['nom' => 'Villa non publiée AV05', 'categorie' => 'villa', 'statut_verification' => 'en_attente']);
    creerUnite($hotel);
    creerUnite($hotel)->update(['active' => false]);
    creerUnite($villa);
    $admin = creerUtilisateur(Role::Admin);
    $this->actingAs($admin)->get(route('admin.tableau'))->assertOk()
        ->assertSee('Une marque de C.E.T SARL')
        ->assertSee('État du catalogue')
        ->assertSeeHtml('<span>Établissements enregistrés</span><b>2</b>')
        ->assertSeeHtml('<span>Établissements publiés</span><b>1</b>')
        ->assertSeeHtml('<span>Unités actives dans ces établissements</span><b>1</b>')
        ->assertSee('Rien à traiter pour le moment.')
        ->assertSee(route('admin.residences').'#catalogue', false)
        ->assertDontSee('Réglages de la plateforme');
});

it('filtre le catalogue administratif sans modifier ni masquer la file de validation', function () {
    $gerant = creerUtilisateur(Role::Gerant);
    creerResidence($gerant, ['nom' => 'Hôtel brouillon AV05', 'categorie' => 'hotel', 'statut_verification' => 'en_attente']);
    creerResidence($gerant, ['nom' => 'Villa brouillon AV05', 'categorie' => 'villa', 'statut_verification' => 'en_attente']);
    creerResidence($gerant, ['nom' => 'Ancien établissement AV05', 'statut_verification' => 'en_attente']);
    creerResidence($gerant, ['nom' => 'Dossier à contrôler AV05', 'categorie' => 'auberge', 'statut_verification' => 'en_attente', 'soumise_le' => now()]);

    Livewire::actingAs(creerUtilisateur(Role::Admin))->test(ListeVerifications::class)
        ->assertSee('Catalogue des établissements (4)')->assertSee('Non publié')
        ->set('categorieCatalogue', 'hotel')->assertSee('Catalogue des établissements (1)')
        ->assertSee('Hôtel brouillon AV05')->assertDontSee('Villa brouillon AV05')
        ->assertSee('Dossier à contrôler AV05')->assertSee('Résidences à valider (1)')
        ->set('categorieCatalogue', 'non_classe')->assertSee('Ancien établissement AV05')->assertDontSee('Hôtel brouillon AV05')
        ->set('categorieCatalogue', 'inconnue')->assertSee('Catalogue des établissements (4)');
});

it('présente chaque dossier groupé une seule fois avec toutes ses unités dans les écrans administratifs', function () {
    configurerGeniusPay();
    $r = creerResidence(creerUtilisateur(Role::Gerant), ['categorie' => 'hotel', 'nom' => 'Hôtel groupe AV05']);
    $a = creerUnite($r);
    $b = creerUnite($r);
    $a->update(['nom' => 'Chambre A AV05']);
    $b->update(['nom' => 'Chambre B AV05']);
    $a->tarifs()->create(['type_periode' => 'standard', 'prix_nuit' => 18000]);
    $b->tarifs()->create(['type_periode' => 'standard', 'prix_nuit' => 22000]);
    $date = prochainVendredi();
    $resa = app(ReservationService::class)->garderDatesGroupe(creerUtilisateur(Role::Client), [$a->id, $b->id], $date, $date->addDays(2), 4);
    payerEtConfirmer($this, fauxGeniusPay(), $resa);

    $this->actingAs(creerUtilisateur(Role::Admin))->get(route('admin.tableau'))->assertOk()
        ->assertSee('Chambre A AV05 · Chambre B AV05')->assertSee('data-l="Hébergements"', false);
    $html = $this->get(route('admin.reservations'))->assertOk()->assertSee('Chambre A AV05 · Chambre B AV05')
        ->assertSee('tab-r', false)->assertSee('data-l="Hébergements"', false)->getContent();
    expect(substr_count($html, 'data-l="N°"'))->toBe(1);
    expect(Reservation::count())->toBe(1);
});

it('conserve les frontières de l’administration et des réglages', function () {
    foreach ([Role::Client, Role::Gerant, Role::Personnel] as $role) {
        $this->actingAs(creerUtilisateur($role))->get(route('admin.tableau'))->assertForbidden();
        $this->get(route('admin.residences'))->assertForbidden();
        $this->get(route('admin.reservations'))->assertForbidden();
    }
    $this->actingAs(creerUtilisateur(Role::Admin))->get(route('admin.tableau'))->assertOk()->assertDontSee('Réglages');
    $this->get(route('admin.reglages'))->assertForbidden();
    $this->actingAs(creerUtilisateur(Role::SuperAdmin))->get(route('admin.tableau'))->assertOk()->assertSee('Réglages');
});
