<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DemandeCdp extends Model
{
    protected $table = 'demandes_cdp';

    protected $fillable = [
        'tresorier_id', 'membre_id', 'membre_nom', 'type', 'statut', 'details', 'reponse', 'traitee_le',
    ];

    protected function casts(): array
    {
        return ['traitee_le' => 'datetime'];
    }

    public function membre(): BelongsTo
    {
        return $this->belongsTo(Membre::class);
    }
}
