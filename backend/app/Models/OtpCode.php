<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;

class OtpCode extends Model
{
    use Prunable;

    public function prunable(): Builder
    {
        return static::where('expire_le', '<', now()->subDay());
    }

    protected $fillable = ['telephone', 'code_hash', 'tentatives', 'expire_le', 'utilise_le', 'ip'];

    protected $hidden = ['code_hash'];

    protected function casts(): array
    {
        return [
            'expire_le' => 'datetime',
            'utilise_le' => 'datetime',
        ];
    }
}
