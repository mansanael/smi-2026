<?php

use App\Http\Controllers\AttestationController;
use App\Http\Controllers\AuthController;
use App\Http\Controllers\ConfidentialiteController;
use App\Http\Controllers\CotisationController;
use App\Http\Controllers\MembreController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PotController;
use App\Http\Controllers\RegistreController;
use App\Http\Controllers\TourController;
use App\Http\Controllers\WebhookController;
use App\Http\Controllers\WhatsappManuelController;
use Illuminate\Support\Facades\Route;

/*
| Authentification par OTP SMS
*/
Route::middleware('throttle:10,1')->group(function () {
    Route::post('/auth/otp/request', [AuthController::class, 'demanderCode']);
    Route::post('/auth/otp/verify', [AuthController::class, 'verifierCode']);
});

/*
| Notifications serveur → serveur (agrégateurs de paiement, Twilio)
*/
Route::post('/webhooks/paydunya', [WebhookController::class, 'paydunya'])->name('webhooks.paydunya');
Route::post('/webhooks/paytech', [WebhookController::class, 'paytech'])->name('webhooks.paytech');
Route::post('/webhooks/twilio/statut/{notification}', [WebhookController::class, 'twilioStatut'])
    ->middleware('signed')->name('webhooks.twilio.statut');

/*
| Espace trésorier·e
*/
Route::middleware(['auth:sanctum', 'throttle:120,1'])->group(function () {
    Route::get('/auth/moi', [AuthController::class, 'moi']);
    Route::put('/auth/profil', [AuthController::class, 'profil']);
    Route::post('/auth/logout', [AuthController::class, 'deconnexion']);

    // F1 — Tontines
    Route::apiResource('pots', PotController::class);
    Route::get('/pots/{pot}/tours', [TourController::class, 'index']);

    // F2 / F3 — Membres et pièces d'identité chiffrées
    Route::apiResource('membres', MembreController::class);
    Route::get('/membres/{membre}/photo', [MembreController::class, 'photo']);
    Route::post('/membres/{membre}/photo', [MembreController::class, 'majPhoto']);
    Route::post('/membres/{membre}/documents', [MembreController::class, 'ajouterDocument']);
    Route::get('/documents/{document}/voir', [MembreController::class, 'voirDocument']);
    Route::delete('/documents/{document}', [MembreController::class, 'supprimerDocument']);

    // F4 / F7 — Encaissements et reçus
    Route::get('/cotisations', [CotisationController::class, 'index']);
    Route::post('/cotisations/lien', [CotisationController::class, 'creerLien']);
    Route::post('/cotisations/especes', [CotisationController::class, 'especes']);
    Route::post('/cotisations/{cotisation}/envoyer-lien', [CotisationController::class, 'envoyerLien']);
    Route::post('/cotisations/{cotisation}/verifier', [CotisationController::class, 'synchroniser']);
    Route::post('/cotisations/{cotisation}/annuler', [CotisationController::class, 'annuler']);
    Route::get('/cotisations/{cotisation}/recu', [CotisationController::class, 'recu']);
    Route::post('/cotisations/{cotisation}/renvoyer-recu', [CotisationController::class, 'renvoyerRecu']);
    Route::get('/cotisations/{cotisation}/partage', [CotisationController::class, 'partage']);

    // Tours de bénéfice
    Route::post('/tours/{tour}/annoncer', [TourController::class, 'annoncer']);
    Route::post('/tours/{tour}/verser', [TourController::class, 'verser']);
    Route::get('/tours/{tour}/preuve', [TourController::class, 'preuve']);

    // Messages à envoyer par le WhatsApp personnel de la trésorière
    Route::get('/whatsapp/membres/{membre}', [WhatsappManuelController::class, 'membre']);
    Route::get('/whatsapp/tours/{tour}', [WhatsappManuelController::class, 'tour']);

    // F6 — Notifications
    Route::get('/notifications', [NotificationController::class, 'index']);
    Route::post('/notifications/rappel', [NotificationController::class, 'rappel'])->middleware('throttle:30,1');
    Route::post('/notifications/appel', [NotificationController::class, 'appel'])->middleware('throttle:10,1');
    Route::post('/notifications/appel-manuel', [NotificationController::class, 'appelManuel'])->middleware('throttle:30,1');

    // F5 — Registre
    Route::get('/registre', [RegistreController::class, 'index']);
    Route::get('/registre/integrite', [RegistreController::class, 'integrite']);
    Route::get('/registre/export', [RegistreController::class, 'exporter']);

    // F8 — Attestations
    Route::get('/membres/{membre}/attestation', [AttestationController::class, 'participation']);

    // Confidentialité (CDP)
    Route::get('/confidentialite', [ConfidentialiteController::class, 'index']);
    Route::put('/confidentialite', [ConfidentialiteController::class, 'majConfiguration']);
    Route::post('/confidentialite/demandes', [ConfidentialiteController::class, 'creerDemande']);
    Route::get('/confidentialite/demandes/{demande}/export', [ConfidentialiteController::class, 'exporterDonnees']);
    Route::post('/confidentialite/demandes/{demande}/traiter', [ConfidentialiteController::class, 'traiter']);
});
