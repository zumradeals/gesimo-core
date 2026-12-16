<?php

use App\Sejours\Livewire\Recherche;
use App\Sejours\Models\Residence;
use App\Sejours\Services\Disponibilites;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

it('garde les anciens établissements non classés dans le catalogue général', function () {
    $ancien = creerLogement();
    $hotel = creerLogement(18000, null, ['categorie' => 'hotel']);
    $service = app(Disponibilites::class);

    expect($ancien->residence->categorie)->toBeNull()
        ->and($service->catalogue()->pluck('unite.id')->all())->toContain($ancien->id, $hotel->id)
        ->and($service->catalogue(categories: ['hotel'])->pluck('unite.id')->all())->toBe([$hotel->id]);
});

it('accepte les six catégories et refuse une catégorie arbitraire en base', function () {
    foreach (array_keys(Residence::CATEGORIES) as $categorie) {
        expect(creerResidence(null, ['categorie' => $categorie])->fresh()->categorie)->toBe($categorie);
    }

    $residence = creerResidence();
    expect(codeRefusBase(fn () => DB::table('residence')->where('id', $residence->id)->update(['categorie' => 'location_brute'])))->toBe('23514');
});

it('filtre les catégories dans la recherche datée et respecte le calendrier et le prix', function () {
    $hotel = creerLogement(18000, null, ['categorie' => 'hotel']);
    $chambreLibre = $hotel->residence->unites()->create(['nom' => 'Chambre 102', 'type' => 'chambre', 'capacite' => 3]);
    $chambreLibre->tarifs()->create(['type_periode' => 'standard', 'prix_nuit' => 21000]);
    creerLogement(40000, null, ['categorie' => 'villa']);
    $a = prochainVendredi();
    $d = $a->addDays(2);
    insererReservationSql($hotel, $a->toDateString(), $d->toDateString(), ['statut' => 'en_attente']);

    $resultats = app(Disponibilites::class)->rechercher($a, $d, categories: ['hotel']);
    expect($resultats->pluck('unite.id')->all())->toBe([$chambreLibre->id])
        ->and($resultats->first()['total'])->toBe(42000);
});

it('une villa entière conserve le verrou anti-chevauchement sur son unité', function () {
    $villa = creerLogement(60000, null, ['categorie' => 'villa'], 6);
    $villa->update(['type' => 'villa']);
    $a = prochainVendredi();
    $d = $a->addDays(2);

    expect(app(Disponibilites::class)->rechercher($a, $d, personnes: 6, types: ['villa'], categories: ['villa'])->pluck('unite.id')->all())->toBe([$villa->id]);
    insererReservationSql($villa, $a->toDateString(), $d->toDateString(), ['statut' => 'en_attente']);

    expect(codeRefusBase(fn () => insererReservationSql($villa, $a->toDateString(), $d->toDateString(), ['statut' => 'en_attente'])))->toBe('23P01')
        ->and(app(Disponibilites::class)->rechercher($a, $d, categories: ['villa'])->isEmpty())->toBeTrue();
});

it('permet de filtrer et réinitialiser les catégories depuis le catalogue Livewire', function () {
    $hotel = creerLogement(18000, null, ['categorie' => 'hotel']);
    $villa = creerLogement(60000, null, ['categorie' => 'villa']);
    $hotel->update(['nom' => 'Chambre AV02']);
    $villa->update(['nom' => 'Villa AV02', 'type' => 'villa']);

    Livewire::test(Recherche::class)->set('categories', ['hotel'])
        ->assertSee('Chambre AV02')->assertDontSee('Villa AV02')
        ->call('reinitialiser')->assertSet('categories', [])
        ->assertSee('Villa AV02');
});
