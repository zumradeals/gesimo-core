<div class="cont av3-property">
    <nav class="lo-fil" aria-label="Fil d’Ariane"><a href="{{ route('accueil') }}">Accueil</a> / <a href="{{ route('recherche', ['commune' => $r->commune]) }}">Hébergements</a></nav>
    <header class="av3-property-head">
        <p class="surtitre">{{ \App\Sejours\Models\Residence::CATEGORIES[$r->categorie] ?? 'Hébergement' }}</p>
        <h1>{{ $r->nom }}</h1>
        <p>{{ $r->commune }}@if($r->quartier) · {{ $r->quartier }}@endif</p>
    </header>
    @if($r->photos->isNotEmpty())
        <div class="av3-property-gallery">
            @foreach($r->photos->take(3) as $photo)
                <x-ui.photo :photo="$photo" classe="h-full w-full" :plat="true" :alt="'Photo de '.$r->nom" />
            @endforeach
        </div>
    @endif
    <section class="av3-property-search">
        <h2>Choisissez vos dates et vos hébergements</h2>
        <div class="av3-property-dates">
            <label class="champ">Arrivée<input class="saisie" type="date" wire:model.live="arrivee" min="{{ now()->toDateString() }}"></label>
            <label class="champ">Départ<input class="saisie" type="date" wire:model.live="depart" min="{{ now()->addDay()->toDateString() }}"></label>
            <label class="champ">Voyageurs<input class="saisie" type="number" wire:model.live="personnes" min="1" max="50"></label>
        </div>
        @if(! $datesValides && ($arrivee !== '' || $depart !== ''))
            <p role="alert" class="petit">Choisissez une arrivée et un départ valides ({{ \App\Sejours\Services\ReglesSejour::nuitsMin() }} à {{ \App\Sejours\Services\ReglesSejour::nuitsMax() }} nuits).</p>
        @endif
    </section>
    <form wire:submit="continuer" class="av3-property-form">
        <div class="av3-property-units">
            <h2>{{ $datesValides ? 'Hébergements disponibles' : 'Les hébergements de cet établissement' }}</h2>
            @forelse($datesValides ? $inventaire : $unites->map(fn ($u) => ['unite' => $u, 'total' => null]) as $ligne)
                @php $u = $ligne['unite']; @endphp
                <article class="av3-unit" wire:key="av3-unit-{{ $u->id }}">
                    <div class="av3-unit-photo"><x-ui.photo :photo="$u->photos->first() ?? $r->photos->first()" classe="h-full w-full" :plat="true" :alt="'Photo de '.$u->nom" /></div>
                    <div><h3><a href="{{ route('logement', ['unite' => $u->id, 'arrivee' => $arrivee, 'depart' => $depart, 'personnes' => $personnes]) }}">{{ $u->nom }}</a></h3>
                        <p>{{ $u->capacite }} voyageur(s) · {{ \App\Sejours\Livewire\Recherche::TYPES[$u->type] ?? $u->type }}</p>
                        <p>{{ $u->equipements->pluck('libelle')->join(' · ') }}</p>
                        <b>{{ \App\Noyau\Services\Format::fcfa($ligne['total'] ?? $u->tarifs->firstWhere('type_periode', 'standard')?->prix_nuit ?? 0) }}</b> <span class="petit">{{ $datesValides ? 'pour le séjour' : '/ nuit (référence)' }}</span>
                    </div>
                    @if($datesValides)<label class="av3-unit-choice"><input type="checkbox" wire:model.live="selection" value="{{ $u->id }}"> Choisir</label>@endif
                </article>
            @empty
                <p class="av3-empty">{{ $datesValides ? 'Aucun hébergement libre à ces dates.' : 'Aucun hébergement n’est actuellement publié.' }}</p>
            @endforelse
        </div>
        <aside class="rv-carte av3-property-summary">
            <h2>Votre séjour</h2>
            <p>Choisissez une ou plusieurs unités du même établissement.</p>
            <div class="ligne"><span>Capacité choisie</span><b>{{ $capacite }} / {{ $personnes }}</b></div>
            <div class="ligne total"><span>Total du séjour</span><b>{{ \App\Noyau\Services\Format::fcfa($total) }}</b></div>
            @error('selection')<p class="erreur-champ" role="alert">{{ $message }}</p>@enderror
            @error('selection.*')<p class="erreur-champ" role="alert">{{ $message }}</p>@enderror
            @error('personnes')<p class="erreur-champ" role="alert">{{ $message }}</p>@enderror
            <button type="submit" class="btn-pl pleine" data-reseau wire:loading.attr="disabled" @disabled(! $datesValides || $capacite < $personnes || $total <= 0)>Continuer</button>
            <p class="petit">Aucune réservation n’est créée à cette étape.</p>
        </aside>
    </form>
</div>
