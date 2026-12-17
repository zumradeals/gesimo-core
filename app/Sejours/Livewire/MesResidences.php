<?php

namespace App\Sejours\Livewire;

use App\Sejours\Models\Residence;
use Livewire\Attributes\Title;
use Livewire\Component;

#[Title('Mes établissements')]
class MesResidences extends Component
{
    public function render()
    {
        return view('livewire.sejours.mes-residences', [
            // Un gérant ne voit que SES résidences.
            'residences' => Residence::where('gerant_id', auth()->id())->with(['documents', 'gerant.profilGerant', 'photos' => fn ($q) => $q->limit(1)])->withCount(['unites', 'unites as unites_actives_count' => fn ($q) => $q->where('active', true)])->latest('id')->get(),
        ]);
    }
}
