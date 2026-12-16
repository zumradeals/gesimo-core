<?php

namespace App\Sejours\Livewire;

use App\Sejours\Models\Residence;
use App\Sejours\Services\Disponibilites;
use App\Sejours\Services\ReglesSejour;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Validator;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

#[Title('Choisir votre hébergement')]
class Etablissement extends Component
{
    public Residence $residence;

    #[Url]
    public string $arrivee = '';

    #[Url]
    public string $depart = '';

    #[Url]
    public int $personnes = 2;

    public array $selection = [];

    public function mount(Residence $residence): void
    {
        abort_unless($residence->estPubliee(), 404);
        $this->residence = $residence;
    }

    public function updatedArrivee(): void
    {
        $this->selection = [];
    }

    public function updatedDepart(): void
    {
        $this->selection = [];
    }

    private function dates(): ?array
    {
        if (Validator::make($this->only(['arrivee', 'depart']), [
            'arrivee' => 'required|date_format:Y-m-d|after_or_equal:today',
            'depart' => 'required|date_format:Y-m-d|after:arrivee',
        ])->fails()) {
            return null;
        }
        $a = CarbonImmutable::parse($this->arrivee)->startOfDay();
        $d = CarbonImmutable::parse($this->depart)->startOfDay();
        $nuits = (int) $a->diffInDays($d);
        return $nuits >= ReglesSejour::nuitsMin() && $nuits <= ReglesSejour::nuitsMax() ? [$a, $d] : null;
    }

    public function continuer(Disponibilites $disponibilites)
    {
        abort_unless($this->residence->estPubliee(), 404);
        $this->validate([
            'personnes' => 'required|integer|min:1|max:50',
            'selection' => 'required|array|min:1|max:50',
            'selection.*' => 'required|integer|min:1|distinct',
        ]);
        $dates = $this->dates();
        if ($dates === null) {
            $this->addError('selection', 'Choisissez des dates de séjour valides.');
            return;
        }
        $ids = array_map('intval', $this->selection);
        $lignes = $disponibilites->inventaireEtablissement($this->residence, ...$dates)->collapse()->filter(fn ($l) => in_array((int) $l['unite']->id, $ids, true));
        if ($lignes->count() !== count($ids) || $lignes->sum('unite.capacite') < $this->personnes) {
            $this->addError('selection', 'Les hébergements choisis ne sont plus libres ou leur capacité est insuffisante.');
            return;
        }
        sort($ids, SORT_NUMERIC);
        return redirect()->route('reserver', [
            'unite' => $ids[0], 'arrivee' => $this->arrivee, 'depart' => $this->depart, 'personnes' => $this->personnes,
        ] + (count($ids) > 1 ? ['unites' => $ids] : []));
    }

    public function render(Disponibilites $disponibilites)
    {
        abort_unless($this->residence->estPubliee(), 404);
        $r = $this->residence->load('photos');
        $dates = $this->dates();
        $inventaire = $dates === null ? collect() : $disponibilites->inventaireEtablissement($r, ...$dates)->collapse();
        $unites = $r->unites()->where('active', true)->whereHas('tarifs', fn ($q) => $q->where('type_periode', 'standard'))->with(['photos', 'tarifs', 'equipements'])->orderBy('id')->get();
        $ids = array_map('strval', array_filter($this->selection, 'is_scalar'));
        $choix = $inventaire->filter(fn ($l) => in_array((string) $l['unite']->id, $ids, true));
        return view('livewire.sejours.etablissement', [
            'r' => $r, 'datesValides' => $dates !== null, 'inventaire' => $inventaire, 'unites' => $unites,
            'total' => $choix->sum('total'), 'capacite' => $choix->sum('unite.capacite'),
        ]);
    }
}
