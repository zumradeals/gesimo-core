<div class="mr-page ev-page">
    <div class="mr-entete"><div><h1>Résidences à valider ({{ $aVerifier->count() }})</h1><p class="petit">Vérifiez les dossiers et consultez le catalogue des établissements.</p></div></div>
    <div class="mr-carte"><h2>Dossiers des gérants à contrôler ({{ $gerantsAControler->count() }})</h2><p class="aide">L’identité se contrôle une fois par gérant.</p>@forelse($gerantsAControler as $p)<a class="pg-recap" href="{{ route('admin.gerant', $p) }}"><b>{{ $p->nom_public }}</b><span class="font-semibold text-marque-600">Contrôler le dossier →</span></a>@empty<p class="aide">Aucun dossier gérant en attente.</p>@endforelse</div>
    @if($justificatifsAControler->isNotEmpty())<div class="mr-carte"><h2>Contrats de bail à contrôler ({{ $justificatifsAControler->count() }})</h2><p class="aide">Le contrat de bail est obligatoire pour mettre une résidence en ligne.</p>@foreach($justificatifsAControler as $r)<a class="pg-recap" href="{{ route('admin.residence', $r) }}"><b>{{ $r->nom }}</b><span class="font-semibold text-marque-600">Contrôler le contrat de bail →</span></a>@endforeach</div>@endif
    <div class="gq-cartes">
        @forelse($aVerifier as $r)
            <a href="{{ route('admin.residence', $r) }}" class="mr-carte" style="text-decoration:none;color:inherit">
                <div class="flex items-center justify-between gap-2"><h2>{{ $r->nom }}</h2><span class="rounded-full bg-amber-100 px-3 py-0.5 text-[13px] font-bold text-amber-800">En attente</span></div>
                <p class="aide">{{ $r->commune }} · {{ \App\Sejours\Models\Residence::CATEGORIES[$r->categorie] ?? 'Non classé' }} · gérant : {{ $r->gerant->nom }} · envoyée {{ $r->soumise_le->diffForHumans() }}</p>
            </a>
        @empty
            <x-ui.alerte type="info" class="md:col-span-2">Aucune résidence en attente de vérification.</x-ui.alerte>
        @endforelse
    </div>

    @if($recentes->isNotEmpty())
        <h2>Décisions récentes</h2>
        <div class="gq-cartes">
            @foreach($recentes as $r)
                <a href="{{ route('admin.residence', $r) }}" class="mr-carte" style="text-decoration:none;color:inherit">
                    <div class="flex items-center justify-between gap-2"><h3 class="font-extrabold">{{ $r->nom }}</h3>@include('livewire.sejours.partiels.statut-residence', ['r' => $r])</div>
                    <p class="aide">{{ $r->commune }} · {{ $r->gerant->nom }}</p>
                </a>
            @endforeach
        </div>
    @endif
    <section id="catalogue" class="mr-carte av5-catalogue-list">
        <div class="av5-section-head"><h2>Catalogue des établissements ({{ $catalogue->total() }})</h2>
            <div class="champ"><label class="etiquette" for="categorieCatalogue">Catégorie</label>
                <select id="categorieCatalogue" class="saisie" wire:model.live="categorieCatalogue">
                    <option value="">Toutes les catégories</option>
                    @foreach($categories as $cle => $libelle)<option value="{{ $cle }}">{{ $libelle }}</option>@endforeach
                    <option value="non_classe">Non classé</option>
                </select>
            </div>
        </div>
        <div class="overflow-x-auto">
            <table class="tab-r av5-table w-full text-left text-[15px]">
                <thead><tr><th>Établissement</th><th>Catégorie</th><th>Gérant</th><th>Unités</th><th>Publication</th></tr></thead>
                <tbody>
                    @forelse($catalogue as $r)
                        <tr wire:key="catalogue-{{ $r->id }}"><td data-l="Établissement"><div>@if($r->statut_verification === 'en_attente' && ! $r->soumise_le)<b>{{ $r->nom }}</b><small class="aide">Brouillon non soumis</small>@else<a class="lien-fl" href="{{ route('admin.residence', $r) }}">{{ $r->nom }}</a>@endif<small class="aide">{{ $r->commune }}</small></div></td><td data-l="Catégorie">{{ $categories[$r->categorie] ?? 'Non classé' }}</td><td data-l="Gérant">{{ $r->gerant->nom }}</td><td data-l="Unités">{{ $r->unites_count }}</td><td data-l="Publication"><span class="mr-badge {{ in_array($r->id, $publies) ? 'av5-published' : 'att' }}">{{ in_array($r->id, $publies) ? 'Publié' : 'Non publié' }}</span></td></tr>
                    @empty<tr><td colspan="5">Aucun établissement dans cette sélection.</td></tr>@endforelse
                </tbody>
            </table>
        </div>
        {{ $catalogue->links() }}
    </section>
</div>
