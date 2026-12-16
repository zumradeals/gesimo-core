<?php

namespace App\Sejours\Livewire;

use App\Noyau\Services\Telephone;
use App\Paiement\Services\PaiementService;
use App\Paiement\Services\ReglagesPaiement;
use App\Sejours\Enums\HeureArriveePrevue;
use App\Sejours\Enums\MotifSejour;
use App\Sejours\Exceptions\ReservationImpossible;
use App\Sejours\Models\Unite;
use App\Sejours\Services\Disponibilites;
use App\Sejours\Services\PiecesVoyageur;
use App\Sejours\Services\ReglesSejour;
use App\Sejours\Services\ReservationService;
use App\Sejours\Services\TarifCalculateur;
use Carbon\CarbonImmutable;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Attributes\Url;
use Livewire\Component;

/** Étape 1 de la réservation : « Vos informations ». Toucher « Continuer » garde les dates puis mène au paiement. */
#[Title('Vos informations')]
class Recapitulatif extends Component
{
    public Unite $unite;

    #[Url]
    public string $arrivee = '';

    #[Url]
    public string $depart = '';

    #[Url]
    public int $personnes = 1;

    #[Url]
    public array $unites = [];

    public string $nom = '';

    public string $telephone = '';

    public string $motif = '';

    public string $motifPrecision = '';

    public string $heureArrivee = 'inconnue';

    public string $message = '';

    public bool $accord = false;

    public ?string $erreur = null;

    public function mount(Unite $unite): void
    {
        $unite->load('residence');
        abort_unless($unite->active && $unite->residence->estPubliee(), 404);
        $this->unite = $unite;

        // Nom et téléphone repris du profil : le voyageur les relit, il ne les retape pas.
        $this->nom = (string) auth()->user()->nom;
        $this->telephone = Telephone::afficher((string) auth()->user()->telephone);
    }

    public function garder(ReservationService $service)
    {
        $this->erreur = null;
        $this->telephone = Telephone::normaliser($this->telephone);

        $this->validate([
            'nom' => 'required|string|max:120',
            'telephone' => ['required', fn ($a, $v, $echec) => Telephone::estValide($v) ? null : $echec('Ce numéro semble incomplet : il faut 10 chiffres.')],
            'motif' => ['required', Rule::in(array_keys(MotifSejour::choix()))],
            'motifPrecision' => ['nullable', 'string', 'max:120', Rule::requiredIf($this->motif === MotifSejour::Autre->value)],
            'heureArrivee' => ['nullable', Rule::in(array_keys(HeureArriveePrevue::choix()))],
            'message' => 'nullable|string|max:500',
            'accord' => 'accepted',
        ], [
            'nom.required' => 'Indiquez votre nom comme sur votre pièce d\'identité.',
            'telephone.required' => 'Indiquez votre numéro de téléphone.',
            'motif.required' => 'Choisissez le motif de votre séjour.',
            'motif.in' => 'Choisissez le motif de votre séjour.',
            'motifPrecision.required' => 'Précisez en quelques mots le motif de votre séjour.',
            'message.max' => 'Votre message est trop long (500 caractères au maximum).',
            'accord.accepted' => 'Cochez la case pour accepter le règlement et les conditions générales.',
        ]);

        try {
            $a = $this->dateOuNull($this->arrivee);
            $d = $this->dateOuNull($this->depart);
            if ($a === null || $d === null) {
                throw new ReservationImpossible('Choisissez des dates valides.');
            }
            $choisies = $this->unitesChoisies();
            if ($this->unites !== [] && ($choisies->isEmpty() || $this->personnes < 1 || $choisies->sum('capacite') < $this->personnes)) {
                throw new ReservationImpossible('Les hébergements sélectionnés ne sont plus valides ou leur capacité est insuffisante.');
            }
            $voyageur = [
                    'nom' => $this->nom,
                    'telephone' => $this->telephone,
                    'motif' => $this->motif,
                    'motif_precision' => $this->motifPrecision,
                    'heure_arrivee' => $this->heureArrivee,
                    'message' => $this->message,
                    'accord_le' => now(),
                ];
            $reservation = $this->unites === []
                ? $service->garderDates(auth()->user(), $this->unite, $a, $d, $this->personnes, $voyageur)
                : $service->garderDatesGroupe(auth()->user(), $choisies->pluck('id')->map(fn ($id) => (int) $id)->all(), $a, $d, $this->personnes, $voyageur);
        } catch (ReservationImpossible $e) {
            $this->erreur = $e->getMessage();

            return null;
        }

        if (app(PaiementService::class)->disponible()) {
            return redirect()->route('payer', $reservation);
        }

        session()->flash('message', 'Vos dates sont gardées. Elles seront libérées automatiquement si la réservation n\'est pas confirmée à temps.');

        return redirect()->route('mes-reservations');
    }

    public function render(TarifCalculateur $tarifs, Disponibilites $disponibilites, ReservationService $service)
    {
        $unite = $this->unite->load(['residence', 'tarifs']);
        $a = $this->dateOuNull($this->arrivee);
        $d = $this->dateOuNull($this->depart);
        $valide = $a && $d && $d->gt($a) && $a->gte(now()->startOfDay());
        $nuits = $valide ? (int) $a->diffInDays($d) : null;
        $horsLimites = $valide && ($nuits < ReglesSejour::nuitsMin() || $nuits > ReglesSejour::nuitsMax());

        $choisies = $this->unitesChoisies();
        $selectionValide = $choisies->isNotEmpty() && ($this->unites === [] || ($this->personnes >= 1 && $choisies->sum('capacite') >= $this->personnes));
        $detail = $valide && ! $horsLimites && $selectionValide
            ? $choisies->map(fn (Unite $u) => $tarifs->detail($u, $a, $d)) : null;
        $total = $detail === null || $detail->contains(fn ($n) => $n === null || $n === []) ? null
            : $detail->sum(fn ($n) => array_sum(array_column($n, 'prix')));
        $libre = $total !== null && $choisies->every(fn (Unite $u) => $disponibilites->estLibre($u, $a, $d));
        [$acompte, $solde] = $total === null ? [null, null] : $service->repartition($unite, $total);

        $limiteAnnulation = null;
        if ($valide && $unite->residence->politique_annulation === 'flexible') {
            $limiteAnnulation = ReglesSejour::limiteAnnulationGratuite($a, ReglagesPaiement::delaiAnnulationGratuiteHeures(), ReglesSejour::heureArrivee());
        }

        return view('livewire.sejours.recapitulatif', [
            'u' => $unite,
            'choisies' => $choisies,
            'selectionValide' => $selectionValide,
            'valide' => $valide,
            'horsLimites' => $horsLimites,
            'nuitsMin' => ReglesSejour::nuitsMin(),
            'nuitsMax' => ReglesSejour::nuitsMax(),
            'nuits' => $nuits,
            'total' => $total,
            'libre' => $libre,
            'acompte' => $acompte,
            'solde' => $solde,
            'suggestions' => $this->unites === [] && $total !== null && ! $libre ? $disponibilites->prochainesDatesLibres($unite, $a, $nuits) : [],
            'limiteAnnulation' => $limiteAnnulation,
            'heureDepart' => ReglesSejour::heureLisible(ReglesSejour::heureDepart()),
            'pieceDejaFournie' => PiecesVoyageur::pieceValide(auth()->user()) !== null,
            'dureeHeures' => ReservationService::dureeGardeMinutes() / 60,
            'dureeMinutes' => ReservationService::dureeGardeMinutes(),
            'motifs' => MotifSejour::choix(),
            'heures' => HeureArriveePrevue::choix(),
        ]);
    }

    private function unitesChoisies(): Collection
    {
        $ancre = $this->unite->fresh();
        if ($ancre === null || ! $ancre->active || ! $ancre->residence->estPubliee()) {
            return collect();
        }
        if ($this->unites === []) {
            return collect([$ancre->load('tarifs')]);
        }
        if (Validator::make(['unites' => $this->unites], [
            'unites' => 'array|min:2|max:50',
            'unites.*' => 'required|integer|min:1|distinct',
        ])->fails()) {
            return collect();
        }
        $ids = array_map('intval', $this->unites);
        if (count(array_unique($ids)) !== count($ids) || ! in_array((int) $ancre->id, $ids, true)) {
            return collect();
        }
        $choisies = Unite::whereIn('id', $ids)->where('residence_id', $ancre->residence_id)
            ->where('active', true)->with('tarifs')->orderBy('id')->get();
        return $choisies->count() === count($ids) ? $choisies : collect();
    }

    private function dateOuNull(string $valeur): ?CarbonImmutable
    {
        if (! preg_match('/^\d{4}-\d{2}-\d{2}$/', $valeur)) {
            return null;
        }
        try {
            $date = CarbonImmutable::createFromFormat('!Y-m-d', $valeur);
            return $date && $date->toDateString() === $valeur ? $date : null;
        } catch (\Throwable) {
            return null;
        }
    }
}
