<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

/**
 * Écriture du registre d'audit.
 *
 * Inaltérable : toute modification ou suppression via l'application est
 * refusée. Chaque écriture contient l'empreinte de la précédente
 * (chaînage SHA-256) : modifier une ligne directement en base casse la
 * chaîne et est détecté par la vérification d'intégrité.
 */
class AuditLog extends Model
{
    protected $fillable = [
        'tresorier_id', 'action', 'auteur', 'description', 'table_affectee',
        'ligne_id', 'ip', 'hash_precedent', 'signature_sha256', 'horodatage',
    ];

    protected function casts(): array
    {
        return ['horodatage' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(fn () => throw new LogicException('Le registre est inaltérable : modification interdite.'));
        static::deleting(fn () => throw new LogicException('Le registre est inaltérable : suppression interdite.'));
    }

    public static function calculerSignature(array $donnees): string
    {
        return hash('sha256', json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    /** Données exactes couvertes par la signature, dans un ordre figé. */
    public function donneesSignees(): array
    {
        return [
            'tresorier_id' => $this->tresorier_id === null ? null : (int) $this->tresorier_id,
            'action' => $this->action,
            'auteur' => $this->auteur,
            'description' => $this->description,
            'table' => $this->table_affectee,
            'ligne_id' => $this->ligne_id === null ? null : (int) $this->ligne_id,
            'horodatage' => $this->horodatage->format('Y-m-d H:i:s'),
            'precedent' => $this->hash_precedent,
        ];
    }
}
