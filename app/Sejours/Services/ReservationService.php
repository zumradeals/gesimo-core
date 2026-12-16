<?php

namespace App\Sejours\Services;

use App\Noyau\Models\Utilisateur;
use App\Noyau\Services\Audit;
use App\Paiement\Services\PlancherAcompte;
use App\Paiement\Services\ReglagesPaiement;
use App\Parametres\Services\Reglages;
use App\Sejours\Enums\HeureArriveePrevue;
use App\Sejours\Enums\MotifSejour;
use App\Sejours\Enums\StatutReservation;
use App\Sejours\Exceptions\ReservationImpossible;
use App\Sejours\Models\Reservation;
use App\Sejours\Models\Unite;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;

class ReservationService
{
    public const CHEVAUCHEMENT = '23P01';

    /** PostgreSQL a interrompu l'une de deux transactions qui se bloquaient mutuellement (deadlock_detected). */
    public const INTERBLOCAGE = '40P01';

    public function __construct(private TarifCalculateur $tarifs) {}

    /** Durée de garde d'une réservation en attente, lue dans les Paramètres (RG-2) : 2 heures par défaut. */
    public static function dureeGardeMinutes(): int
    {
        return Reglages::entier('reservation.duree_blocage_minutes');
    }

    /**
     * Réservation provisoire : les dates sont gardées pour le client jusqu'à l'expiration.
     *
     * @param  array{nom?: string, telephone?: string, motif?: string, motif_precision?: ?string, heure_arrivee?: ?string, message?: ?string, accord_le?: ?CarbonInterface}|null  $voyageur
     *                                                                                                                                                                                       Informations demandées à l'étape « Vos informations » (page de réservation) ; null pour les appels internes sans formulaire.
     */
    public function garderDates(Utilisateur $client, Unite $unite, CarbonInterface $arrivee, CarbonInterface $depart, int $personnes, ?array $voyageur = null): Reservation
    {
        Gate::forUser($client)->authorize('create', Reservation::class);
        $this->verifierDates($arrivee, $depart);
        $this->verifierDuree($arrivee, $depart);
        $infos = $voyageur === null ? [] : $this->informationsVoyageur($voyageur);

        $unite->loadMissing('residence', 'tarifs');
        if (! $unite->active || ! $unite->residence->estPubliee()) {
            throw new ReservationImpossible('Ce logement n\'est pas disponible à la réservation.');
        }
        if ($personnes < 1 || $personnes > $unite->capacite) {
            throw new ReservationImpossible("Ce logement accueille de 1 à {$unite->capacite} personnes.");
        }

        $total = $this->tarifs->total($unite, $arrivee, $depart);
        if ($total === null) {
            throw new ReservationImpossible('Ce logement n\'a pas encore de prix.');
        }
        [$acompte, $solde] = $this->repartition($unite, $total);

        // Un double appui sur « Réserver » (ou un rechargement) ne crée pas une seconde réservation : on reprend la première.
        if (($deja = $this->reservationIdentiqueEnAttente($client, $unite, $arrivee, $depart)) !== null) {
            return $this->completerInformations($deja, $infos);
        }

        try {
            $reservation = $this->enregistrer(fn () => Reservation::create($infos + [
                'unite_id' => $unite->id,
                'client_id' => $client->id,
                'date_arrivee' => $arrivee->toDateString(),
                'date_depart' => $depart->toDateString(),
                'nombre_personnes' => $personnes,
                'montant_total' => $total,
                'acompte' => $acompte,
                'solde' => $solde,
                'statut' => StatutReservation::EnAttente,
                'origine' => 'plateforme',
                'expire_le' => now()->addMinutes(self::dureeGardeMinutes()),
                'cree_par' => $client->id,
                // Conditions en vigueur à la création : un changement ultérieur des Paramètres ne les modifie pas.
                'commission_pourcentage' => ReglagesPaiement::commissionPourcentage(),
                'annulation_delai_heures' => ReglagesPaiement::delaiAnnulationGratuiteHeures(),
                'annulation_heure_arrivee' => ReglagesPaiement::heureArrivee(),
                'heure_depart' => ReglesSejour::heureDepart(),
            ]), $unite, $arrivee, $depart);
        } catch (ReservationImpossible $e) {
            // Deux envois en même temps : la base a refusé le second ; s'il vient de la même personne, on lui rend la première.
            if (($deja = $this->reservationIdentiqueEnAttente($client, $unite, $arrivee, $depart)) !== null) {
                return $this->completerInformations($deja, $infos);
            }
            throw $e;
        }

        return $reservation;
    }

    /**
     * Un dossier et un paiement pour des unités physiques distinctes d'un même établissement.
     * @param list<int> $uniteIds
     */
    public function garderDatesGroupe(Utilisateur $client, array $uniteIds, CarbonInterface $arrivee, CarbonInterface $depart, int $personnes, ?array $voyageur = null): Reservation
    {
        Gate::forUser($client)->authorize('create', Reservation::class);
        $this->verifierDates($arrivee, $depart);
        $this->verifierDuree($arrivee, $depart);
        if (count($uniteIds) < 2 || count($uniteIds) > 50
            || count(array_filter($uniteIds, fn ($id) => is_int($id) && $id > 0)) !== count($uniteIds)
            || count(array_unique($uniteIds)) !== count($uniteIds)) {
            throw new ReservationImpossible('Choisissez de 2 à 50 unités distinctes.');
        }
        sort($uniteIds, SORT_NUMERIC);
        $infos = $voyageur === null ? [] : $this->informationsVoyageur($voyageur);

        try {
            return DB::transaction(function () use ($client, $uniteIds, $arrivee, $depart, $personnes, $infos) {
                // Ordre stable des verrous. La contrainte d'exclusion protège aussi contre les réservations simples et blocages.
                $unites = Unite::whereIn('id', $uniteIds)->orderBy('id')->lockForUpdate()->get();
                if ($unites->count() !== count($uniteIds)) {
                    throw new ReservationImpossible('Un hébergement sélectionné n’existe plus.');
                }
                $unites->load(['residence', 'tarifs']);
                $principale = $unites->first();
                if ($unites->contains(fn (Unite $u) => ! $u->active || $u->residence_id !== $principale->residence_id)
                    || ! $principale->residence->estPubliee()) {
                    throw new ReservationImpossible('Toutes les unités doivent être disponibles dans le même établissement publié.');
                }
                if ($personnes < 1 || $personnes > $unites->sum('capacite')) {
                    throw new ReservationImpossible('La capacité des unités choisies est insuffisante.');
                }

                // Un deuxième envoi identique reprend le dossier, jamais un dossier simple ni un autre lot.
                $candidats = Reservation::where('client_id', $client->id)->where('unite_id', $principale->id)
                    ->whereNotNull('details_unites')->where('nombre_personnes', $personnes)
                    ->whereDate('date_arrivee', $arrivee->toDateString())->whereDate('date_depart', $depart->toDateString())
                    ->where('statut', StatutReservation::EnAttente->value)->where('expire_le', '>', now())
                    ->lockForUpdate()->get();
                $existant = $candidats->first(fn (Reservation $r) => array_column($r->details_unites, 'unite_id') === $uniteIds);
                if ($existant !== null) {
                    return $this->completerInformations($existant, $infos);
                }

                $lignes = $unites->map(function (Unite $unite) use ($arrivee, $depart) {
                    $detail = $this->tarifs->detail($unite, $arrivee, $depart);
                    if ($detail === null || $detail === []) {
                        throw new ReservationImpossible('Un logement sélectionné n’a pas de tarif.');
                    }

                    return ['unite_id' => (int) $unite->id, 'nom' => $unite->nom,
                        'montant_total' => array_sum(array_column($detail, 'prix')), 'premiere_nuit' => $detail[0]['prix']];
                })->all();
                $total = array_sum(array_column($lignes, 'montant_total'));
                [$acompte, $solde] = $this->repartition($principale, $total);

                return Reservation::create($infos + [
                    'unite_id' => $principale->id,
                    'details_unites' => $lignes,
                    'client_id' => $client->id,
                    'date_arrivee' => $arrivee->toDateString(),
                    'date_depart' => $depart->toDateString(),
                    'nombre_personnes' => $personnes,
                    'montant_total' => $total,
                    'acompte' => $acompte,
                    'solde' => $solde,
                    'statut' => StatutReservation::EnAttente,
                    'origine' => 'plateforme',
                    'expire_le' => now()->addMinutes(self::dureeGardeMinutes()),
                    'cree_par' => $client->id,
                    'commission_pourcentage' => ReglagesPaiement::commissionPourcentage(),
                    'annulation_delai_heures' => ReglagesPaiement::delaiAnnulationGratuiteHeures(),
                    'annulation_heure_arrivee' => ReglagesPaiement::heureArrivee(),
                    'heure_depart' => ReglesSejour::heureDepart(),
                ]);
            }, 5);
        } catch (QueryException $e) {
            if (in_array((string) $e->getCode(), [self::CHEVAUCHEMENT, self::INTERBLOCAGE], true)) {
                throw ReservationImpossible::datesIndisponibles('Une des unités n’est plus libre. Aucune unité du groupe n’a été réservée.');
            }
            throw $e;
        }
    }

    /** Un second envoi du formulaire met à jour les informations de la même réservation (jamais les montants). */
    private function completerInformations(Reservation $reservation, array $infos): Reservation
    {
        if ($infos !== []) {
            $reservation->update($infos);
        }

        return $reservation;
    }

    /**
     * Informations du voyageur contrôlées et prêtes à être enregistrées.
     *
     * @return array<string, mixed>
     */
    private function informationsVoyageur(array $voyageur): array
    {
        $nom = trim((string) ($voyageur['nom'] ?? ''));
        $motif = MotifSejour::tryFrom((string) ($voyageur['motif'] ?? ''));
        $precision = trim((string) ($voyageur['motif_precision'] ?? ''));
        $heure = HeureArriveePrevue::tryFrom((string) ($voyageur['heure_arrivee'] ?? ''));
        $message = trim((string) ($voyageur['message'] ?? ''));

        if ($nom === '') {
            throw new ReservationImpossible('Indiquez votre nom comme sur votre pièce d\'identité.');
        }
        if ($motif === null) {
            throw new ReservationImpossible('Choisissez le motif de votre séjour.');
        }
        if ($motif === MotifSejour::Autre && $precision === '') {
            throw new ReservationImpossible('Précisez en quelques mots le motif de votre séjour.');
        }
        if (($voyageur['accord_le'] ?? null) === null) {
            throw new ReservationImpossible('Vous devez accepter le règlement de la résidence et les conditions générales.');
        }

        return [
            'nom_client' => mb_substr($nom, 0, 255),
            'telephone_client' => ($t = trim((string) ($voyageur['telephone'] ?? ''))) === '' ? null : mb_substr($t, 0, 30),
            'motif_sejour' => $motif->value,
            'motif_precision' => $motif === MotifSejour::Autre ? mb_substr($precision, 0, 120) : null,
            'heure_arrivee_prevue' => $heure?->value,
            'message_gerant' => $message === '' ? null : mb_substr($message, 0, 500),
            'conditions_acceptees_le' => $voyageur['accord_le'],
        ];
    }

    private function reservationIdentiqueEnAttente(Utilisateur $client, Unite $unite, CarbonInterface $arrivee, CarbonInterface $depart): ?Reservation
    {
        return Reservation::where('client_id', $client->id)->where('unite_id', $unite->id)->whereNull('details_unites')
            ->whereDate('date_arrivee', $arrivee->toDateString())->whereDate('date_depart', $depart->toDateString())
            ->where('statut', StatutReservation::EnAttente->value)->where('expire_le', '>', now())->latest('id')->first();
    }

    /** Jusqu'à la veille de l'arrivée, le voyageur peut encore corriger l'heure d'arrivée prévue et son message au gérant. */
    public static function informationsModifiables(Reservation $reservation): bool
    {
        return $reservation->origine === 'plateforme'
            && in_array($reservation->statut, [StatutReservation::EnAttente, StatutReservation::Confirmee], true)
            && now()->startOfDay()->lt($reservation->date_arrivee->startOfDay());
    }

    /** Modifie seulement l'heure d'arrivée prévue et le message : jamais les dates, le prix ni le paiement. */
    public function modifierInformations(Reservation $reservation, Utilisateur $client, ?string $heureArrivee, ?string $message): Reservation
    {
        Gate::forUser($client)->authorize('modifierInformations', $reservation);
        if (! self::informationsModifiables($reservation)) {
            throw new ReservationImpossible('Ces informations ne peuvent plus être modifiées : la veille de l\'arrivée est passée.');
        }
        $heure = HeureArriveePrevue::tryFrom((string) $heureArrivee);
        if ($heureArrivee !== null && $heureArrivee !== '' && $heure === null) {
            throw new ReservationImpossible('Choisissez une heure d\'arrivée dans la liste.');
        }
        $message = trim((string) $message);
        if (mb_strlen($message) > 500) {
            throw new ReservationImpossible('Votre message est trop long (500 caractères au maximum).');
        }

        $reservation->update(['heure_arrivee_prevue' => $heure?->value, 'message_gerant' => $message === '' ? null : $message]);
        Audit::enregistrer('reservation.infos_modifiees', $reservation, ['champs' => ['heure_arrivee_prevue', 'message_gerant']], $client);

        return $reservation->fresh();
    }

    /** RG-5 : réservation prise par téléphone, gratuite, sans commission ; elle bloque seulement le calendrier. */
    public function creerHorsPlateforme(Utilisateur $gerant, Unite $unite, CarbonInterface $arrivee, CarbonInterface $depart, string $nomClient, ?string $telephoneClient = null): Reservation
    {
        $unite->loadMissing('residence');
        Gate::forUser($gerant)->authorize('creerHorsPlateforme', [Reservation::class, $unite]);
        $this->verifierDates($arrivee, $depart);

        if (trim($nomClient) === '') {
            throw new ReservationImpossible('Le nom du client est obligatoire.');
        }

        $reservation = $this->enregistrer(fn () => Reservation::create([
            'unite_id' => $unite->id,
            'client_id' => null,
            'nom_client' => trim($nomClient),
            'telephone_client' => $telephoneClient ?: null,
            'date_arrivee' => $arrivee->toDateString(),
            'date_depart' => $depart->toDateString(),
            'montant_total' => 0,
            'acompte' => 0,
            'solde' => 0,
            'statut' => StatutReservation::HorsPlateforme,
            'origine' => 'hors_plateforme',
            'cree_par' => $gerant->id,
        ]), $unite, $arrivee, $depart);

        Audit::enregistrer('reservation.hors_plateforme_creee', $reservation, [], $gerant);

        return $reservation;
    }

    public function changerStatut(Reservation $reservation, StatutReservation $cible): Reservation
    {
        $horsPlateforme = $reservation->origine === 'hors_plateforme';
        if (! $reservation->statut->peutPasserA($cible, $horsPlateforme)) {
            throw new ReservationImpossible("Une réservation « {$reservation->statut->libelle()} » ne peut pas passer à « {$cible->libelle()} ».");
        }

        try {
            DB::transaction(fn () => $reservation->update(['statut' => $cible]));
        } catch (QueryException $e) {
            throw $this->traduire($e, $reservation->unite, $reservation->date_arrivee, $reservation->date_depart);
        }

        return $reservation;
    }

    /** Libère les réservations « En attente » dont le délai est passé (RG-2). Renvoie le nombre libéré. */
    public function expirerLesReservations(): int
    {
        return DB::table('reservation')
            ->where('statut', StatutReservation::EnAttente->value)
            ->where('expire_le', '<=', now())
            ->update(['statut' => StatutReservation::Expiree->value, 'updated_at' => now()]);
    }

    /** Première période déjà occupée qui gêne ces dates, pour un message clair. @return array{debut: CarbonImmutable, fin: CarbonImmutable}|null */
    public function periodeEnConflit(Unite $unite, CarbonInterface $arrivee, CarbonInterface $depart): ?array
    {
        $ligne = DB::selectOne(
            "SELECT lower(periode) AS debut, upper(periode) AS fin FROM occupation_unite
             WHERE unite_id = ? AND periode && daterange(?, ?, '[)') ORDER BY lower(periode) LIMIT 1",
            [$unite->id, $arrivee->toDateString(), $depart->toDateString()],
        );

        return $ligne ? ['debut' => CarbonImmutable::parse($ligne->debut), 'fin' => CarbonImmutable::parse($ligne->fin)] : null;
    }

    private function verifierDates(CarbonInterface $arrivee, CarbonInterface $depart): void
    {
        if ($depart->copy()->startOfDay()->lte($arrivee->copy()->startOfDay())) {
            throw new ReservationImpossible('La date de départ doit être après la date d\'arrivée.');
        }
        if ($arrivee->copy()->startOfDay()->lt(now()->startOfDay())) {
            throw new ReservationImpossible('La date d\'arrivée ne peut pas être dans le passé.');
        }
    }

    /** Durée de la réservation en ligne : entre le séjour minimum et le séjour maximum réglés dans les Paramètres. */
    private function verifierDuree(CarbonInterface $arrivee, CarbonInterface $depart): void
    {
        $nuits = (int) $arrivee->copy()->startOfDay()->diffInDays($depart->copy()->startOfDay());
        if ($nuits < ReglesSejour::nuitsMin()) {
            $min = ReglesSejour::nuitsMin();
            throw new ReservationImpossible("Le séjour minimum est de {$min} nuit".($min > 1 ? 's' : '').'.');
        }
        if ($nuits > ReglesSejour::nuitsMax()) {
            $max = ReglesSejour::nuitsMax();
            throw new ReservationImpossible("Au-delà de {$max} nuits, la réservation en ligne n'est pas possible : contactez-nous pour organiser un long séjour.");
        }
    }

    /** @return array{0: int, 1: int} acompte à payer en ligne, solde à payer au gérant */
    public function repartition(Unite $unite, int $total): array
    {
        $residence = $unite->residence;
        if ($residence->mode_paiement === 'acompte' && PlancherAcompte::acompteEstPossible()) {
            $acompte = PlancherAcompte::montant($total, max((int) $residence->pourcentage_acompte, PlancherAcompte::pourcentageMinimum()));

            return [$acompte, $total - $acompte];
        }

        return [$total, 0]; // tout payer en ligne
    }

    private function enregistrer(callable $creation, Unite $unite, CarbonInterface $arrivee, CarbonInterface $depart): Reservation
    {
        try {
            // Point de sauvegarde : l'éventuelle transaction englobante reste utilisable. Si deux réservations des mêmes dates
            // se croisent, PostgreSQL peut en interrompre une (« deadlock ») : Laravel la rejoue, et elle reçoit alors le refus normal.
            return DB::transaction($creation, 5);
        } catch (QueryException $e) {
            throw $this->traduire($e, $unite, $arrivee, $depart);
        }
    }

    private function traduire(QueryException $e, Unite $unite, CarbonInterface $arrivee, CarbonInterface $depart): \Throwable
    {
        if ((string) $e->getCode() === self::INTERBLOCAGE) {
            return new ReservationImpossible('Beaucoup de personnes réservent en même temps : réessayez dans un instant. Rien n\'a été réservé.');
        }
        if ((string) $e->getCode() !== self::CHEVAUCHEMENT) {
            return $e;
        }

        $conflit = $this->periodeEnConflit($unite, $arrivee, $depart);

        return ReservationImpossible::datesIndisponibles($conflit
            ? 'Ce logement n\'est pas libre du '.$conflit['debut']->translatedFormat('j M').' au '.$conflit['fin']->translatedFormat('j M').'.'
            : null);
    }
}
