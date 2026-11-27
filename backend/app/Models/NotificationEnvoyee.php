<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class NotificationEnvoyee extends Model
{
    protected $table = 'notifications_envoyees';

    protected $fillable = [
        'tresorier_id', 'membre_id', 'telephone', 'canal', 'type', 'contenu',
        'statut', 'fournisseur', 'identifiant_fournisseur', 'erreur',
    ];

    public function membre(): BelongsTo
    {
        return $this->belongsTo(Membre::class);
    }
}
