<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Tour extends Model
{
    protected $fillable = [
        'pot_id', 'membre_id', 'numero', 'date_prevue', 'montant_verse', 'verse_le',
        'mode_versement', 'preuve_chemin', 'preuve_empreinte', 'annonce_le',
    ];

    protected $hidden = ['preuve_chemin'];

    protected function casts(): array
    {
        return [
            'date_prevue' => 'date:Y-m-d',
            'verse_le' => 'datetime',
            'annonce_le' => 'datetime',
            'numero' => 'integer',
            'montant_verse' => 'integer',
        ];
    }

    public function pot(): BelongsTo
    {
        return $this->belongsTo(Pot::class);
    }

    public function membre(): BelongsTo
    {
        return $this->belongsTo(Membre::class);
    }
}
