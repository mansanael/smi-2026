<?php

use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

// Interface de la trésorière : en ligne, l'application React compilée (public/spa) est servie
// par Laravel à la même adresse que l'API ; en développement, redirection vers Vite.
$interface = function () {
    $page = public_path('spa/index.html');

    return is_file($page)
        ? response()->file($page, ['Content-Type' => 'text/html; charset=UTF-8', 'Cache-Control' => 'no-cache'])
        : redirect(config('tontine.frontend_url'));
};

Route::get('/', $interface);

// Pages publiques pour les membres (aucun compte nécessaire)
Route::get('/paiement/retour/{reference}', [PublicController::class, 'retourPaiement'])->name('paiement.retour');
Route::get('/recus/{reference}', [PublicController::class, 'recu'])->middleware('signed')->name('recus.telecharger');
Route::get('/versements/{tour}', [PublicController::class, 'versement'])->middleware('signed')->name('versements.telecharger');
Route::get('/verifier/{reference}', [PublicController::class, 'verifier'])->middleware('throttle:30,1')->name('verifier');

// Toutes les autres pages de l'interface (/tontines, /membres…) : même fichier, React fait le routage
Route::fallback(function () use ($interface) {
    abort_if(request()->is('api/*') || ! request()->isMethod('GET'), 404);

    return $interface();
});
