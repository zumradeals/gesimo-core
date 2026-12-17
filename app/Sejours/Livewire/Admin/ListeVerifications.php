<?php

namespace App\Sejours\Livewire\Admin;

use App\Sejours\Models\ProfilGerant;
use App\Sejours\Models\Residence;
use Illuminate\Support\Facades\Gate;
use Livewire\Attributes\Title;
use Livewire\Component;
use Livewire\Attributes\Url;
use Livewire\WithPagination;

#[Title('Résidences à vérifier')]
class ListeVerifications extends Component
{
    use WithPagination;

    #[Url]
    public string $categorieCatalogue = '';

    public function updatedCategorieCatalogue(): void
    {
        $this->resetPage('cataloguePage');
    }

    public function mount(): void
    {
        abort_unless(Gate::allows('voir-verifications'), 403);
    }

    public function render()
    {
        Gate::authorize('voir-verifications');
        $catalogue = Residence::query()->with('gerant')->withCount('unites')
            ->when($this->categorieCatalogue === 'non_classe', fn ($q) => $q->whereNull('categorie'))
            ->when(array_key_exists($this->categorieCatalogue, Residence::CATEGORIES), fn ($q) => $q->where('categorie', $this->categorieCatalogue))
            ->latest('id')->paginate(25, ['*'], 'cataloguePage');
        $publies = Residence::publiee()->whereIn('id', $catalogue->getCollection()->modelKeys())->pluck('id')->all();

        return view('livewire.admin.liste-verifications', [
            'catalogue' => $catalogue,
            'publies' => $publies,
            'categories' => Residence::CATEGORIES,
            'gerantsAControler' => ProfilGerant::where(fn ($q) => $q->where('reprise_a_revoir', true)->orWhereHas('documents', fn ($d) => $d->where('statut', 'en_attente')->whereNull('remplace_le')))->with('utilisateur')->orderBy('id')->get(),
            'justificatifsAControler' => Residence::whereHas('documents', fn ($d) => $d->where('type', 'justificatif_droit_gestion')->where('statut', 'en_attente')->whereNull('remplace_le'))->with('gerant')->get(),
            'aVerifier' => Residence::where('statut_verification', 'en_attente')->whereNotNull('soumise_le')->with('gerant')->orderBy('soumise_le')->get(),
            'recentes' => Residence::whereIn('statut_verification', ['verifiee', 'refusee', 'suspendue'])->with('gerant')->latest('verifiee_le')->limit(15)->get(),
        ]);
    }
}
