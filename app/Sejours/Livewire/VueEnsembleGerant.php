<?php

namespace App\Sejours\Livewire;

use App\Noyau\Enums\Role;
use App\Sejours\Enums\StatutReservation;
use App\Sejours\Models\Reservation;
use App\Sejours\Models\Residence;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Vue d’ensemble')]
class VueEnsembleGerant extends Component
{
    public function render()
    {
        abort_unless(auth()->user()?->aRole(Role::Gerant), 403);

        // L'écran donne une synthèse des propriétés du gérant, jamais des propriétés d'un autre compte.
        $proprietes = Residence::where('gerant_id', auth()->id());
        $reservations = Reservation::whereHas('unite.residence', fn ($q) => $q->where('gerant_id', auth()->id()))
            ->whereNotIn('statut', [StatutReservation::EnAttente->value, StatutReservation::Expiree->value]);
        $avenir = (clone $reservations)
            ->whereIn('statut', [
                StatutReservation::Confirmee->value, StatutReservation::ArriveeEnregistree->value,
                StatutReservation::Litige->value, StatutReservation::HorsPlateforme->value,
            ])->whereDate('date_depart', '>=', today());
        $actives = (clone $avenir)->whereIn('statut', [StatutReservation::Confirmee->value, StatutReservation::ArriveeEnregistree->value]);

        return view('livewire.sejours.vue-ensemble-gerant', [
            'nbEtablissements' => (clone $proprietes)->count(),
            'nbPublies' => (clone $proprietes)->publiee()->count(),
            'nbAVenir' => (clone $avenir)->count(),
            'montantSejours' => (int) $actives->sum('montant_total'),
            'nbArrivees' => (clone $reservations)->where('statut', StatutReservation::Confirmee->value)->whereDate('date_arrivee', today())->count(),
            'nbDeparts' => (clone $reservations)->where('statut', StatutReservation::ArriveeEnregistree->value)->whereDate('date_depart', today())->count(),
            'recents' => (clone $reservations)->with(['unite.residence', 'client'])->latest('id')->limit(6)->get(),
        ]);
    }
}
