<div>
    <x-site.bandeau :titre="'À propos '.\App\Parametres\Services\Marque::deNom()" sous="Une marque de C.E.T SARL dédiée à l’hospitalité et aux séjours en Côte d’Ivoire." surtitre="Qui sommes-nous" />
    <section class="sect"><div class="cont deux-col">
        <div class="bloc">
            <span class="surtitre">Notre mission</span>
            <h2>Réserver un séjour en toute confiance</h2>
            <p>AVELIS est la marque d’hospitalité du pôle Immobilier &amp; Patrimoine de C.E.T SARL (Continentale d’Équipement et de Travaux). La plateforme rapproche les voyageurs des exploitants d’hôtels, villas, auberges, maisons d’hôtes, résidences touristiques et appartements meublés en Côte d’Ivoire.</p>
            <p>Le prix total est affiché avant de payer, les règles d'annulation sont claires, et chaque réservation est suivie de bout en bout.</p>
            <div style="margin-top:14px"><a href="{{ route('contact') }}" class="btn-sec">Nous écrire</a></div>
        </div>
        <div class="carte-a bloc">
            <span class="surtitre">Notre entreprise mère</span>
            <h2>C.E.T SARL</h2>
            <p>Le pôle Immobilier &amp; Patrimoine accompagne également les projets de vente, de location immobilière et de gestion de biens. Ces activités sont distinctes des réservations de séjours sur AVELIS.</p>
            <a href="{{ config('institution.cetsarl_url') }}" rel="noreferrer" class="btn-sec">Découvrir C.E.T SARL</a>
        </div>
    </div></section>
    <section class="sect alt"><div class="cont">
        <div class="sect-t"><span class="surtitre">Nos engagements</span><h2>Ce que vous pouvez attendre de nous</h2></div>
        <div class="grille3">
            <div class="av"><x-ui.icone nom="bouclier" classe="ic gros" /><h3>Établissements vérifiés</h3><p>Identité du gérant et annonce contrôlées avant publication. La certification du gérant et le badge de gestion de chaque établissement sont distincts et facultatifs.</p></div>
            <div class="av"><x-ui.icone nom="prix" classe="ic gros" /><h3>Prix clair</h3><p>Le prix total est affiché avant de payer, sans frais cachés.</p></div>
            <div class="av"><x-ui.icone nom="carte" classe="ic gros" /><h3>Paiement sécurisé</h3><p>Wave, Orange Money, MTN Money ou carte, via un prestataire de paiement sécurisé.</p></div>
        </div>
    </div></section>
    <section class="cta-par"><div class="cont cta-in">
        <div><h2>Une question ? Parlons-en.</h2><p>Notre équipe vous répond sous 24 h (jours ouvrés).</p></div>
        <div class="cta-b"><a href="{{ route('contact') }}" class="btn-or grand">Nous contacter</a></div>
    </div></section>
</div>
