<?php

namespace App\Providers;

use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
    }

    public function boot(): void
    {
        // Évite l'erreur MySQL « 1071 La clé est trop longue » sur les anciennes versions
        Schema::defaultStringLength(191);

        // En production derrière HTTPS, toutes les URL générées (IPN, reçus signés) sont en https
        if (str_starts_with((string) config('app.url'), 'https://')) {
            URL::forceScheme('https');
        }
    }
}
