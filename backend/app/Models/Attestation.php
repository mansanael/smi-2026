<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Attestation extends Model
{
    protected $fillable = ['reference', 'membre_id', 'pot_id', 'du', 'au', 'total', 'nombre_versements', 'references', 'empreinte', 'editee_le'];

    protected function casts(): array
    {
        return [
            'du' => 'date',
            'au' => 'date',
            'references' => 'array',
            'editee_le' => 'datetime',
        ];
    }

    public function membre(): BelongsTo
    {
        return $this->belongsTo(Membre::class);
    }

    public function pot(): BelongsTo
    {
        return $this->belongsTo(Pot::class);
    }

    /** Données scellées : recalculées à partir des versements actuellement enregistrés. */
    public function donneesActuelles(): array
    {
        $cotisations = Cotisation::whereIn('reference', $this->references)
            ->where('membre_id', $this->membre_id)->where('statut', 'confirme')
            ->orderBy('date_paiement')->orderBy('id')->get(['reference', 'montant']);

        return self::donnees($this->reference, $this->membre_id, $this->pot_id,
            $this->du?->toDateString(), $this->au?->toDateString(),
            $cotisations->pluck('montant', 'reference')->all(), $this->editee_le->format('Y-m-d H:i:s'));
    }

    public static function donnees(string $reference, int $membreId, int $potId, ?string $du, ?string $au, array $versements, string $date): array
    {
        return [
            'type' => 'attestation',
            'reference' => $reference,
            'membre_id' => $membreId,
            'pot_id' => $potId,
            'du' => $du,
            'au' => $au,
            'versements' => array_map('intval', $versements),
            'total' => (int) array_sum($versements),
            'date' => $date,
        ];
    }
}
