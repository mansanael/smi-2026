<?php

namespace App\Models;

use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Une tontine (« pot »).
 *
 * Calendrier : l'échéance n° 1 tombe le jour de date_debut, puis une
 * échéance par période (jour, semaine ou mois). À chaque échéance,
 * `beneficiaires_par_tour` membres reçoivent le pot, dans l'ordre des tours.
 */
class Pot extends Model
{
    protected $fillable = [
        'tresorier_id', 'nom', 'montant', 'periode', 'date_debut',
        'beneficiaires_par_tour', 'delai_grace_jours', 'regle_sortie',
        'rappels_auto', 'archive', 'archive_le',
    ];

    protected function casts(): array
    {
        return [
            'date_debut' => 'date:Y-m-d',
            'montant' => 'integer',
            'beneficiaires_par_tour' => 'integer',
            'delai_grace_jours' => 'integer',
            'rappels_auto' => 'boolean',
            'archive' => 'boolean',
            'archive_le' => 'datetime',
        ];
    }

    public function tresorier(): BelongsTo
    {
        return $this->belongsTo(Tresorier::class);
    }

    public function membres(): HasMany
    {
        return $this->hasMany(Membre::class);
    }

    public function membresActifs(): HasMany
    {
        return $this->hasMany(Membre::class)->where('archive', false);
    }

    public function cotisations(): HasMany
    {
        return $this->hasMany(Cotisation::class);
    }

    public function tours(): HasMany
    {
        return $this->hasMany(Tour::class);
    }

    /** Date de l'échéance n (n ≥ 1). */
    public function dateEcheance(int $n): CarbonImmutable
    {
        $debut = CarbonImmutable::parse($this->date_debut)->startOfDay();
        $decalage = max(0, $n - 1);

        return match ($this->periode) {
            'quotidienne' => $debut->addDays($decalage),
            'hebdomadaire' => $debut->addWeeks($decalage),
            default => $debut->addMonthsNoOverflow($decalage),
        };
    }

    /** Nombre d'échéances du cycle complet (chaque membre reçoit une fois). */
    public function nombreEcheances(): int
    {
        $n = $this->membresActifs()->count();
        $b = max(1, (int) $this->beneficiaires_par_tour);

        return (int) ceil($n / $b);
    }

    /** Nombre d'échéances déjà arrivées à la date donnée (borné au cycle). */
    public function echeancesEchues(?CarbonImmutable $date = null): int
    {
        $date = ($date ?? CarbonImmutable::now())->startOfDay();
        $debut = CarbonImmutable::parse($this->date_debut)->startOfDay();

        if ($date->lt($debut)) {
            return 0;
        }

        $n = match ($this->periode) {
            'quotidienne' => (int) $debut->diffInDays($date) + 1,
            'hebdomadaire' => intdiv((int) $debut->diffInDays($date), 7) + 1,
            default => (int) floor($debut->diffInMonths($date)) + 1,
        };

        $total = $this->nombreEcheances();

        return $total > 0 ? min($n, $total) : $n;
    }

    /** Numéro de l'échéance en cours (0 si la tontine n'a pas démarré). */
    public function echeanceCourante(?CarbonImmutable $date = null): int
    {
        return $this->echeancesEchues($date);
    }

    public function estTerminee(?CarbonImmutable $date = null): bool
    {
        $total = $this->nombreEcheances();

        return $total > 0
            && $this->tours()->whereNotNull('verse_le')->count() >= $this->membresActifs()->count();
    }

    public function libellePeriode(): string
    {
        return match ($this->periode) {
            'quotidienne' => 'jour',
            'hebdomadaire' => 'semaine',
            default => 'mois',
        };
    }
}
