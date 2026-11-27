<?php

namespace App\Console\Commands;

use App\Models\NotificationEnvoyee;
use App\Services\NotificationService;
use Illuminate\Console\Command;

/**
 * Cahier des charges §9.5 : « SMS si le membre n'a pas confirmé la
 * réception sous 24 h ». S'appuie sur les accusés de lecture WhatsApp
 * transmis par Twilio (nécessite APP_URL en HTTPS public).
 */
class RepliSms extends Command
{
    protected $signature = 'tontine:repli-sms';

    protected $description = 'Envoie un SMS pour les messages WhatsApp importants non lus après 24 h';

    public function handle(NotificationService $service): int
    {
        if (! str_starts_with((string) config('app.url'), 'https://')) {
            $this->warn('Accusés de lecture inactifs : APP_URL doit être une URL publique en https://');

            return self::SUCCESS;
        }

        $liste = NotificationEnvoyee::with('membre.pot')
            ->where('canal', 'whatsapp')->where('statut', 'envoye')->where('repli_effectue', false)
            ->whereIn('type', ['rappel', 'escalade', 'tour', 'lien_paiement'])
            ->whereNotIn('statut_livraison', ['read'])
            ->whereBetween('created_at', [now()->subHours(48), now()->subHours(24)])
            ->limit(500)->get();

        $n = 0;
        foreach ($liste as $notification) {
            if ($service->replierSurSms($notification)) {
                $n++;
            }
        }

        $this->info("{$n} SMS de repli envoyé(s).");

        return self::SUCCESS;
    }
}
