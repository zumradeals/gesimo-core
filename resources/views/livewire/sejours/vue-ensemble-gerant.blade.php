<div class="mr-page av4-dashboard">
    <header class="av4-welcome">
        <div>
            <span class="av4-kicker">AVELIS · Espace partenaire</span>
            <h1>Vue d’ensemble</h1>
            <p>Gérez vos établissements, vos hébergements et vos séjours.</p>
        </div>
        <a class="btn-pl" href="{{ route('gerant.residence.nouvelle') }}"><x-ui.icone nom="plus" classe="ic" /> Ajouter un établissement</a>
    </header>

    <section class="av4-stats" aria-label="Votre activité">
        <a class="av4-stat" href="{{ route('gerant.residences') }}">
            <span class="av4-stat-icon"><x-ui.icone nom="batiment" classe="ic" /></span>
            <span>Mes établissements</span><strong>{{ $nbEtablissements }}</strong>
            <small>{{ $nbPublies }} publié(s) sur AVELIS</small>
        </a>
        <a class="av4-stat" href="{{ route('gerant.reservations') }}">
            <span class="av4-stat-icon av4-stat-blue"><x-ui.icone nom="liste" classe="ic" /></span>
            <span>Réservations à venir</span><strong>{{ $nbAVenir }}</strong>
            <small>Dossiers, pas nombre de chambres</small>
        </a>
        <div class="av4-stat">
            <span class="av4-stat-icon av4-stat-sand"><x-ui.icone nom="argent" classe="ic" /></span>
            <span>Montant des séjours confirmés à venir ou en cours</span><strong>{{ \App\Noyau\Services\Format::fcfa($montantSejours) }}</strong>
            <small>Prix total des dossiers, pas un montant encaissé ou à reverser.</small>
        </div>
    </section>

    <div class="av4-dash-grid">
        <section class="av4-panel">
            <div class="av4-panel-head"><h2>Activité récente</h2><a class="lien-fl" href="{{ route('gerant.reservations') }}">Voir les réservations →</a></div>
            <div class="av4-activity">
                @forelse($recents as $r)
                    <article class="av4-trip" wire:key="recent-{{ $r->id }}">
                        <span class="av4-trip-icon"><x-ui.icone nom="calendrier" classe="ic" /></span>
                        <div><b>{{ $r->libelleUnites() }}</b>
                            <p>{{ $r->unite->residence->nom }} · #{{ $r->id }}</p>
                            <p>{{ $r->date_arrivee->translatedFormat('j M') }} → {{ $r->date_depart->translatedFormat('j M Y') }}</p>
                        </div>
                        <x-ui.badge-statut :statut="$r->statut" />
                    </article>
                @empty
                    <div class="av4-empty"><x-ui.icone nom="liste" classe="ic" /><p>Aucune réservation pour le moment.</p><small>Les dossiers confirmés et les réservations par téléphone apparaîtront ici.</small></div>
                @endforelse
            </div>
        </section>
        <div class="av4-dash-side">
            <section class="av4-panel">
                <div class="av4-panel-head"><h2>Aujourd’hui</h2><small>{{ now()->translatedFormat('j F Y') }}</small></div>
                <div class="av4-today"><span>Arrivées attendues</span><strong>{{ $nbArrivees }}</strong></div>
                <div class="av4-today"><span>Départs prévus</span><strong>{{ $nbDeparts }}</strong></div>
                <a class="btn-pl pleine" href="{{ route('gerant.arrivees') }}">Gérer les arrivées et départs</a>
            </section>
            <section class="av4-panel av4-links">
                <h2>Accès rapides</h2>
                <a href="{{ route('gerant.calendrier') }}"><x-ui.icone nom="calendrier" classe="ic" /> Disponibilités <span aria-hidden="true">→</span></a>
                <a href="{{ route('gerant.verification') }}"><x-ui.icone nom="bouclier" classe="ic" /> Ma vérification <span aria-hidden="true">→</span></a>
                <a href="{{ route('gerant.argent') }}"><x-ui.icone nom="argent" classe="ic" /> Sommes dues <span aria-hidden="true">→</span></a>
            </section>
        </div>
    </div>
</div>
