<?php

use Illuminate\Support\Facades\Schedule;

/*
| Tâches automatiques — à activer sur le serveur avec une seule ligne cron :
|   * * * * * cd /chemin/backend && php artisan schedule:run >> /dev/null 2>&1
*/

// Vérifie auprès de l'agrégateur les paiements en attente (filet de sécurité si un IPN est perdu)
Schedule::command('tontine:verifier-paiements')->everyFiveMinutes()->withoutOverlapping();

// Rappels de cotisation, annonces de tour et escalades (chaque heure : respecte l'heure choisie par la trésorière)
Schedule::command('tontine:rappels')->hourly()->withoutOverlapping();

// Repli SMS des messages WhatsApp non lus après 24 h
Schedule::command('tontine:repli-sms')->hourly()->withoutOverlapping();

// Destruction des pièces d'identité un an après l'archivage du pot (CDP)
Schedule::command('tontine:purger-pieces')->dailyAt('02:00')->withoutOverlapping();
// Nettoyage des codes OTP expirés
Schedule::command('model:prune', ['--model' => [\App\Models\OtpCode::class]])->daily();
