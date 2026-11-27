<?php

namespace App\Services;

use App\Models\ConfigurationNotification;
use App\Models\Membre;
use App\Models\NotificationEnvoyee;
use App\Services\Messagerie\FournisseurNonConfigure;
use App\Services\Messagerie\OrangeSms;
use App\Services\Messagerie\ResultatEnvoi;
use App\Services\Messagerie\SmsDriver;
use App\Services\Messagerie\Twilio;
use Illuminate\Support\Facades\URL;

/**
 * Hiérarchie des canaux (cahier des charges §9.5) :
 *   1. WhatsApp par défaut (si le membre l'a et si le canal est activé) ;
 *   2. SMS si pas de WhatsApp, si l'envoi WhatsApp échoue, ou si le message
 *      WhatsApp n'est pas livré (accusé Twilio) — repli SMS activé ;
 *   3. Appel vocal réservé aux escalades (option à activer).
 * Chaque tentative est journalisée dans notifications_envoyees.
 */
class NotificationService
{
    public function __construct(private readonly Twilio $twilio)
    {
    }

    public function sms(): SmsDriver
    {
        return config('tontine.sms_driver') === 'twilio' ? $this->twilio : app(OrangeSms::class);
    }

    /** Envoi du code OTP par SMS. Lève FournisseurNonConfigure si aucune clé. */
    public function envoyerOtp(string $telephone, string $code, int $minutes): ResultatEnvoi
    {
        $resultat = $this->sms()->envoyer($telephone, Messages::otp($code, $minutes));

        NotificationEnvoyee::create([
            'telephone' => $telephone,
            'canal' => 'sms',
            'type' => 'otp',
            'contenu' => Messages::otp('••••••', $minutes),
            'statut' => $resultat->succes ? 'envoye' : 'echec',
            'fournisseur' => $resultat->fournisseur,
            'identifiant_fournisseur' => $resultat->identifiant,
            'statut_livraison' => $resultat->statutLivraison,
            'erreur' => $resultat->erreur,
        ]);

        return $resultat;
    }

    /**
     * Notifie un membre selon la hiérarchie des canaux.
     *
     * @return NotificationEnvoyee[] les tentatives effectuées
     */
    public function notifierMembre(
        Membre $membre,
        string $type,
        string $texte,
        array $variables = [],
        ?string $mediaUrl = null,
        bool $urgent = false,
    ): array {
        $config = $this->configuration($membre);
        $tentatives = [];

        $whatsappPossible = $membre->a_whatsapp && $config->rappels_whatsapp;

        if ($whatsappPossible) {
            $n = $this->tenterWhatsApp($membre, $type, $texte, $variables, $mediaUrl);
            $tentatives[] = $n;

            $repli = $n->statut === 'echec' && $config->repli_sms;
            if ($repli || $urgent) {
                $tentatives[] = $this->tenterSms($membre, $type, $texte);
                if ($repli) {
                    $n->forceFill(['repli_effectue' => true])->save();
                }
            }
        } else {
            // Pas de WhatsApp : le SMS fonctionne sur tous les téléphones.
            $tentatives[] = $this->tenterSms($membre, $type, $texte);
        }

        return $tentatives;
    }

    /** Appel vocal d'escalade (si l'option est activée par la trésorière). */
    public function appelerMembre(Membre $membre, string $texte, string $type = 'escalade'): NotificationEnvoyee
    {
        $config = $this->configuration($membre);

        if (! $config->appel_vocal_critique) {
            return $this->journaliser($membre, 'appel', $type, $texte, ResultatEnvoi::echec('twilio',
                "Appel vocal désactivé dans les réglages de confidentialité."));
        }

        return $this->executer($membre, 'appel', $type, $texte,
            fn (?string $url) => $this->twilio->appeler($membre->telephone, $texte, $url));
    }

    /** Repli SMS déclenché après un échec de livraison WhatsApp signalé par Twilio. */
    public function replierSurSms(NotificationEnvoyee $notification): ?NotificationEnvoyee
    {
        if ($notification->canal !== 'whatsapp' || $notification->repli_effectue || ! $notification->membre) {
            return null;
        }

        $config = $this->configuration($notification->membre);
        if (! $config->repli_sms) {
            return null;
        }

        $notification->forceFill(['repli_effectue' => true])->save();

        return $this->tenterSms($notification->membre, $notification->type, $notification->contenu);
    }

    private function tenterWhatsApp(Membre $m, string $type, string $texte, array $variables, ?string $mediaUrl): NotificationEnvoyee
    {
        $template = config("services.twilio.templates.{$type}");

        return $this->executer($m, 'whatsapp', $type, $texte,
            fn (?string $url) => $this->twilio->whatsapp($m->telephone, $texte, $template ?: null, $variables, $mediaUrl, $url));
    }

    private function tenterSms(Membre $m, string $type, string $texte): NotificationEnvoyee
    {
        $driver = $this->sms();

        return $this->executer($m, 'sms', $type, $texte,
            fn (?string $url) => $driver->envoyer($m->telephone, $texte, $driver instanceof Twilio ? $url : null));
    }

    /**
     * Crée la ligne de journal, appelle le fournisseur avec une URL d'accusé
     * signée, puis enregistre le résultat.
     */
    private function executer(Membre $m, string $canal, string $type, string $texte, callable $envoi): NotificationEnvoyee
    {
        $n = NotificationEnvoyee::create([
            'tresorier_id' => $m->pot?->tresorier_id,
            'membre_id' => $m->id,
            'telephone' => $m->telephone,
            'canal' => $canal,
            'type' => $type,
            'contenu' => $texte,
            'statut' => 'echec',
            'statut_livraison' => 'queued',
        ]);

        try {
            $resultat = $envoi($this->urlAccuse($n));
        } catch (FournisseurNonConfigure $e) {
            $resultat = ResultatEnvoi::echec($canal === 'sms' ? (string) config('tontine.sms_driver') : 'twilio', $e->getMessage());
        }

        $n->forceFill([
            'statut' => $resultat->succes ? 'envoye' : 'echec',
            'fournisseur' => $resultat->fournisseur,
            'identifiant_fournisseur' => $resultat->identifiant,
            'statut_livraison' => $resultat->statutLivraison,
            'erreur' => $resultat->erreur,
        ])->save();

        return $n;
    }

    private function journaliser(Membre $m, string $canal, string $type, string $texte, ResultatEnvoi $r): NotificationEnvoyee
    {
        return NotificationEnvoyee::create([
            'tresorier_id' => $m->pot?->tresorier_id,
            'membre_id' => $m->id,
            'telephone' => $m->telephone,
            'canal' => $canal,
            'type' => $type,
            'contenu' => $texte,
            'statut' => $r->succes ? 'envoye' : 'echec',
            'fournisseur' => $r->fournisseur,
            'statut_livraison' => $r->statutLivraison,
            'erreur' => $r->erreur,
        ]);
    }

    /** Twilio exige une URL publique en HTTPS pour les accusés de livraison. */
    private function urlAccuse(NotificationEnvoyee $n): ?string
    {
        if (! str_starts_with((string) config('app.url'), 'https://')) {
            return null;
        }

        return URL::signedRoute('webhooks.twilio.statut', ['notification' => $n->id]);
    }

    private function configuration(Membre $m): ConfigurationNotification
    {
        return ConfigurationNotification::firstOrCreate(['tresorier_id' => $m->pot->tresorier_id]);
    }
}
