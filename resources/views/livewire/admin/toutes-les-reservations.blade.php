<div class="mr-page ev-page">
    <div class="mr-entete"><div><h1>Toutes les réservations</h1></div></div>
    <div class="champ max-w-xs"><label class="etiquette" for="statut">Statut</label>
        <select id="statut" wire:model.live="statut" class="saisie"><option value="">Tous</option>@foreach($statuts as $s)<option value="{{ $s->value }}">{{ $s->libelle() }}</option>@endforeach</select></div>
    <div class="carte overflow-x-auto p-0 lg:p-0">
        <table class="tab-r av5-table w-full min-w-[640px] text-left text-[15px]">
            <thead><tr class="border-b border-trait text-gris-doux"><th class="p-3">N°</th><th class="p-3">Client</th><th class="p-3">Hébergements</th><th class="p-3">Dates</th><th class="p-3">Statut</th><th class="p-3 text-right">Total</th></tr></thead>
            <tbody>
            @forelse($reservations as $r)
                <tr class="border-b border-trait last:border-0"><td data-l="N°" class="p-3">#{{ $r->id }}</td><td data-l="Client" class="p-3">{{ $r->client?->nom ?? $r->nom_client }}</td><td data-l="Hébergements" class="p-3">{{ $r->libelleUnites() }} <span class="aide">· {{ $r->unite->residence->nom }}</span></td><td data-l="Dates" class="p-3">{{ $r->date_arrivee->translatedFormat('j M') }} → {{ $r->date_depart->translatedFormat('j M Y') }}</td><td data-l="Statut" class="p-3"><x-ui.badge-statut :statut="$r->statut" /></td><td data-l="Total" class="p-3 text-right">{{ \App\Noyau\Services\Format::fcfa($r->montant_total) }}</td></tr>
            @empty
                <tr><td colspan="6" class="p-4 text-gris-doux">Aucune réservation.</td></tr>
            @endforelse
            </tbody>
        </table>
    </div>
    {{ $reservations->links() }}
</div>
