<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ConfigurationNotification extends Model
{
    protected $table = 'configurations_notifications';

    protected $fillable = [
        'tresorier_id', 'rappels_whatsapp', 'repli_sms', 'appel_vocal_critique',
        'heure_rappel', 'jours_avant_escalade',
    ];

    protected $attributes = [
        'rappels_whatsapp' => true,
        'repli_sms' => true,
        'appel_vocal_critique' => false,
        'heure_rappel' => 9,
        'jours_avant_escalade' => 7,
    ];

    protected function casts(): array
    {
        return [
            'rappels_whatsapp' => 'boolean',
            'repli_sms' => 'boolean',
            'appel_vocal_critique' => 'boolean',
            'heure_rappel' => 'integer',
            'jours_avant_escalade' => 'integer',
        ];
    }

    public function tresorier(): BelongsTo
    {
        return $this->belongsTo(Tresorier::class);
    }
}
