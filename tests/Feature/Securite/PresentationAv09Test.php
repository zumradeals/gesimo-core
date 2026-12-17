<?php

use App\Presentation\Reset;

it('interdit toute réinitialisation AV09 hors de son instance dédiée', function () {
    config(['presentation.enabled' => true, 'presentation.password' => str_repeat('a', 20)]);
    expect(fn () => Reset::run())->toThrow(RuntimeException::class, 'Environnement DÉMO isolé requis.');
    $this->get('/')->assertOk()->assertDontSee('DÉMONSTRATION PRIVÉE');
    $this->post('/presentation/reinitialiser', ['mode' => 'empty'])->assertNotFound();
});
