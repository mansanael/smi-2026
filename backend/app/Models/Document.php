<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Document extends Model
{
    protected $fillable = ['membre_id', 'type', 'nom_original', 'mime', 'chemin_fichier', 'empreinte_sha256', 'chiffre'];

    protected $hidden = ['chemin_fichier'];

    protected function casts(): array
    {
        return ['chiffre' => 'boolean'];
    }

    public function membre(): BelongsTo
    {
        return $this->belongsTo(Membre::class);
    }
}
