<?php

namespace App\Sejours\Models;

use App\Noyau\Models\Utilisateur;
use App\Paiement\Models\Paiement;
use App\Sejours\Enums\StatutReservation;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Reservation extends Model
{
    protected $table = 'reservation';

    protected $fillable = [
        'unite_id', 'details_unites', 'client_id', 'nom_client', 'telephone_client', 'date_arrivee', 'date_depart',
        'montant_total', 'acompte', 'solde', 'statut', 'origine', 'expire_le', 'cree_par', 'nombre_personnes',
        'commission_pourcentage', 'annulation_motif', 'annulee_le', 'annulation_delai_heures', 'annulation_heure_arrivee',
        'motif_sejour', 'motif_precision', 'heure_arrivee_prevue', 'message_gerant', 'conditions_acceptees_le', 'heure_depart',
    ];

    protected function casts(): array
    {
        return [
            'date_arrivee' => 'date',
            'date_depart' => 'date',
            'expire_le' => 'datetime',
            'annulee_le' => 'datetime',
            'conditions_acceptees_le' => 'datetime',
            'montant_total' => 'integer',
            'acompte' => 'integer',
            'solde' => 'integer',
            'statut' => StatutReservation::class,
            'details_unites' => 'array',
        ];
    }

    public function unite(): BelongsTo
    {
        return $this->belongsTo(Unite::class);
    }

    public function scopePourUnite(Builder $query, int $uniteId): void
    {
        $query->where(fn ($q) => $q->where('reservation.unite_id', $uniteId)
            ->orWhereExists(fn ($l) => $l->selectRaw('1')->from('reservation_unite')
                ->whereColumn('reservation_unite.reservation_id', 'reservation.id')
                ->where('reservation_unite.unite_id', $uniteId)));
    }

    public function libelleUnites(): string
    {
        return $this->details_unites === null
            ? $this->unite->nom
            : implode(' · ', array_column($this->details_unites, 'nom'));
    }

    public function premiereNuitGroupe(): ?int
    {
        return $this->details_unites === null ? null : array_sum(array_column($this->details_unites, 'premiere_nuit'));
    }

    public function paiements(): HasMany
    {
        return $this->hasMany(Paiement::class);
    }

    public function avis(): HasOne
    {
        return $this->hasOne(Avis::class);
    }

    public function client(): BelongsTo
    {
        return $this->belongsTo(Utilisateur::class, 'client_id');
    }
}
