<?php

use App\Http\Controllers\PublicController;
use Illuminate\Support\Facades\Route;

Route::get('/', fn () => redirect(config('tontine.frontend_url')));

// Pages publiques pour les membres (aucun compte nécessaire)
Route::get('/paiement/retour/{reference}', [PublicController::class, 'retourPaiement'])->name('paiement.retour');
Route::get('/recus/{reference}', [PublicController::class, 'recu'])->middleware('signed')->name('recus.telecharger');
Route::get('/versements/{tour}', [PublicController::class, 'versement'])->middleware('signed')->name('versements.telecharger');
Route::get('/verifier/{reference}', [PublicController::class, 'verifier'])->middleware('throttle:30,1')->name('verifier');
