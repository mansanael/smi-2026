<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Cotisation extends Model
{
    public const MODES_MOBILE = ['wave', 'orange_money', 'free_money'];

    public const LIBELLES_MODES = [
        'wave' => 'Wave',
        'orange_money' => 'Orange Money',
        'free_money' => 'Free Money',
        'especes' => 'Espèces',
    ];

    protected $fillable = [
        'membre_id', 'pot_id', 'montant', 'mode_paiement', 'statut', 'reference',
        'fournisseur', 'token_fournisseur', 'lien_paiement', 'reponse_fournisseur',
        'telephone_payeur', 'date_paiement', 'recu_chemin', 'recu_empreinte',
        'saisi_par', 'note',
    ];

    protected $hidden = ['reponse_fournisseur', 'recu_chemin'];

    protected function casts(): array
    {
        return [
            'montant' => 'integer',
            'date_paiement' => 'datetime',
            'reponse_fournisseur' => 'array',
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

    public function libelleMode(): string
    {
        return self::LIBELLES_MODES[$this->mode_paiement] ?? $this->mode_paiement;
    }

    public static function nouvelleReference(string $prefixe = 'TNT'): string
    {
        do {
            $ref = $prefixe . '-' . now()->format('ymd') . '-' . strtoupper(bin2hex(random_bytes(3)));
        } while (self::where('reference', $ref)->exists());

        return $ref;
    }
}
