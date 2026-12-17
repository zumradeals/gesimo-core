<?php

use App\Noyau\Enums\Role;

it('habille toutes les pages principales du voyageur avec la marque AVELIS', function () {
    $this->actingAs(creerUtilisateur(Role::Client));
    foreach (['compte', 'mes-reservations', 'profil'] as $route) {
        $this->get(route($route))->assertOk()
            ->assertSee('espace-client', false)
            ->assertSeeHtml('<strong>AVELIS</strong>')
            ->assertSee('Une marque de C.E.T SARL')
            ->assertSee('Navigation mobile')
            ->assertSee('Mes réservations')
            ->assertSee('Mon profil')
            ->assertDontSee('class="site-f"', false);
    }
    $this->get(route('compte'))->assertOk()
        ->assertSee('av7-heading', false)
        ->assertSee('Votre prochain séjour')
        ->assertSee('pas encore de séjour à venir')
        ->assertSee('Rien à faire pour le moment');
});

it('maintient les actions réelles et la confidentialité des réservations', function () {
    configurerGeniusPay();
    $r = reservationAPayer();
    $this->actingAs($r->client)->get(route('compte'))->assertOk()
        ->assertSee('Payez pour garder vos dates')
        ->assertSee(route('payer', $r), false);
    $this->get(route('reservation.detail', $r))->assertOk()
        ->assertSee('espace-client', false)
        ->assertSee('Une marque de C.E.T SARL');

    $this->actingAs(creerUtilisateur(Role::Client))
        ->get(route('reservation.detail', $r))->assertNotFound();
});
