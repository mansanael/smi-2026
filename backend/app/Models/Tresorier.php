<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Laravel\Sanctum\HasApiTokens;

class Tresorier extends Authenticatable
{
    use HasApiTokens;

    protected $fillable = ['nom', 'telephone', 'telephone_verifie_le', 'derniere_connexion'];

    protected $hidden = ['remember_token'];

    protected function casts(): array
    {
        return [
            'telephone_verifie_le' => 'datetime',
            'derniere_connexion' => 'datetime',
        ];
    }

    public function pots(): HasMany
    {
        return $this->hasMany(Pot::class);
    }

    public function configuration(): HasOne
    {
        return $this->hasOne(ConfigurationNotification::class);
    }

    public function configurationNotifications(): ConfigurationNotification
    {
        return ConfigurationNotification::firstOrCreate(['tresorier_id' => $this->id]);
    }

    public function getAuthPassword()
    {
        return ''; // connexion uniquement par OTP SMS
    }

    public function nomAffiche(): string
    {
        return $this->nom ?: ('Trésorier·e ' . $this->telephone);
    }
}
