<?php

use App\Noyau\Enums\Role;
use App\Parametres\Services\Parametres;

it('relie la vitrine AVELIS au site institutionnel sur toutes les pages publiques', function () {
    foreach (['accueil', 'a-propos', 'recherche', 'devenir-partenaire'] as $route) {
        $this->get(route($route))->assertOk()
            ->assertSee('Une marque de C.E.T SARL')
            ->assertSeeHtml('href="https://cetsarl.dgafrique.com"');
    }

    $this->get(route('a-propos'))->assertOk()
        ->assertSee('Continentale d’Équipement et de Travaux')
        ->assertSee('maisons d’hôtes')
        ->assertSee('Ces activités sont distinctes');
});

it('présente le rattachement dans l’administration sans ouvrir ses droits aux voyageurs', function () {
    $this->actingAs(creerUtilisateur(Role::Admin))
        ->get(route('admin.tableau'))->assertOk()
        ->assertSee('Rattachement institutionnel')
        ->assertSeeHtml('href="https://cetsarl.dgafrique.com"');

    $this->actingAs(creerUtilisateur(Role::Client))
        ->get(route('admin.tableau'))->assertForbidden();
});

it('conserve la présentation libre administrée et ses liens institutionnels', function () {
    Parametres::definir('general.a_propos', "Notre présentation personnalisée.");

    $this->get(route('a-propos'))->assertOk()
        ->assertSee('Notre présentation personnalisée.')
        ->assertSeeHtml('href="https://cetsarl.dgafrique.com"');
});
