<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Membre extends Model
{
    protected $fillable = [
        'pot_id', 'nom', 'telephone', 'adresse', 'photo', 'a_whatsapp',
        'ordre_tour', 'consentement_date', 'consentement_ip', 'archive',
    ];

    protected $hidden = ['photo', 'consentement_ip'];

    protected function casts(): array
    {
        return [
            'consentement_date' => 'datetime',
            'ordre_tour' => 'integer',
            'a_whatsapp' => 'boolean',
            'archive' => 'boolean',
        ];
    }

    public function pot(): BelongsTo
    {
        return $this->belongsTo(Pot::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(Document::class);
    }

    public function cotisations(): HasMany
    {
        return $this->hasMany(Cotisation::class);
    }

    public function tour(): HasOne
    {
        return $this->hasOne(Tour::class);
    }

    public function appartientA(Tresorier|int|null $tresorier): bool
    {
        $id = $tresorier instanceof Tresorier ? $tresorier->id : $tresorier;

        return $this->pot && (int) $this->pot->tresorier_id === (int) $id;
    }

    public function totalPaye(): int
    {
        return (int) $this->cotisations()->where('statut', 'confirme')->sum('montant');
    }

    /**
     * Situation financière et de tour du membre à une date donnée.
     */
    public function situation(?CarbonImmutable $date = null): array
    {
        $date = ($date ?? CarbonImmutable::now())->startOfDay();
        $pot = $this->pot;
        $montant = max(1, (int) $pot->montant);

        $echues = $pot->echeancesEchues($date);
        $du = $montant * $echues;
        $paye = $this->totalPaye();
        $reste = max(0, $du - $paye);

        $prochaineNonPayee = intdiv($paye, $montant) + 1;
        $joursRetard = 0;
        $statutPaiement = 'a_jour';

        if ($echues === 0) {
            $statutPaiement = 'pas_commence';
        } elseif ($reste > 0) {
            $dateDue = $pot->dateEcheance($prochaineNonPayee);
            $limite = $dateDue->addDays((int) $pot->delai_grace_jours);
            $joursRetard = $date->gt($limite) ? (int) $dateDue->diffInDays($date) : 0;
            $statutPaiement = $joursRetard > 0 ? 'retard' : 'a_payer';
        }

        $tour = $this->relationLoaded('tour') ? $this->tour : $this->tour()->first();
        $statutTour = 'a_venir';
        if ($tour?->verse_le) {
            $statutTour = 'a_recu';
        } elseif ($tour && $echues >= $tour->numero) {
            $statutTour = 'tour';
        }

        return [
            'echeances_echues' => $echues,
            'montant_du' => $du,
            'montant_paye' => $paye,
            'reste_a_payer' => $reste,
            'statut_paiement' => $statutPaiement,
            'jours_retard' => $joursRetard,
            'statut_tour' => $statutTour,
            'tour_numero' => $tour?->numero,
            'tour_date' => $tour?->date_prevue?->format('Y-m-d'),
        ];
    }
}
