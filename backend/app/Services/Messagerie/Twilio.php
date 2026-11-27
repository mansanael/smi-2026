<?php

namespace App\Services\Messagerie;

use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Client Twilio : SMS, WhatsApp Business et appels vocaux.
 */
class Twilio implements SmsDriver
{
    public function nom(): string
    {
        return 'twilio';
    }

    private function cfg(): array
    {
        $cfg = config('services.twilio');

        if (empty($cfg['account_sid']) || empty($cfg['auth_token'])) {
            throw new FournisseurNonConfigure('Twilio non configuré (TWILIO_ACCOUNT_SID, TWILIO_AUTH_TOKEN).');
        }

        return $cfg;
    }

    public function envoyer(string $telephone, string $message, ?string $urlStatut = null): ResultatEnvoi
    {
        $cfg = $this->cfg();

        $params = ['To' => $telephone, 'Body' => $message];
        if (! empty($cfg['messaging_service_sid'])) {
            $params['MessagingServiceSid'] = $cfg['messaging_service_sid'];
        } elseif (! empty($cfg['sms_from'])) {
            $params['From'] = $cfg['sms_from'];
        } else {
            throw new FournisseurNonConfigure('Twilio SMS : renseignez TWILIO_MESSAGING_SERVICE_SID ou TWILIO_SMS_FROM.');
        }

        if ($urlStatut) {
            $params['StatusCallback'] = $urlStatut;
        }

        return $this->poster('Messages.json', $params);
    }

    /**
     * Envoi WhatsApp. Si un modèle (Content SID) est fourni, il est utilisé :
     * c'est obligatoire pour écrire à un membre hors de la fenêtre de 24 h.
     */
    public function whatsapp(
        string $telephone,
        string $message,
        ?string $contentSid = null,
        array $variables = [],
        ?string $mediaUrl = null,
        ?string $urlStatut = null,
    ): ResultatEnvoi {
        $cfg = $this->cfg();

        if (empty($cfg['whatsapp_from'])) {
            throw new FournisseurNonConfigure('WhatsApp non configuré (TWILIO_WHATSAPP_FROM).');
        }

        $params = [
            'To' => 'whatsapp:' . $telephone,
            'From' => 'whatsapp:' . ltrim(str_replace('whatsapp:', '', $cfg['whatsapp_from'])),
        ];

        if ($contentSid) {
            $params['ContentSid'] = $contentSid;
            $params['ContentVariables'] = json_encode((object) $variables, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        } else {
            $params['Body'] = $message;
            if ($mediaUrl) {
                $params['MediaUrl'] = $mediaUrl;
            }
        }

        if ($urlStatut) {
            $params['StatusCallback'] = $urlStatut;
        }

        return $this->poster('Messages.json', $params);
    }

    /** Appel vocal avec message lu en français (synthèse vocale). */
    public function appeler(string $telephone, string $message, ?string $urlStatut = null): ResultatEnvoi
    {
        $cfg = $this->cfg();

        if (empty($cfg['voice_from'])) {
            throw new FournisseurNonConfigure('Appels vocaux non configurés (TWILIO_VOICE_FROM).');
        }

        $texte = htmlspecialchars($message, ENT_XML1 | ENT_QUOTES, 'UTF-8');
        $twiml = '<Response><Say language="fr-FR">' . $texte . '</Say><Pause length="1"/>'
            . '<Say language="fr-FR">Je répète. ' . $texte . '</Say></Response>';

        $params = ['To' => $telephone, 'From' => $cfg['voice_from'], 'Twiml' => $twiml];
        if ($urlStatut) {
            $params['StatusCallback'] = $urlStatut;
        }

        return $this->poster('Calls.json', $params);
    }

    private function poster(string $ressource, array $params): ResultatEnvoi
    {
        $cfg = $this->cfg();

        try {
            /** @var Response $reponse */
            $reponse = Http::asForm()
                ->withBasicAuth($cfg['account_sid'], $cfg['auth_token'])
                ->acceptJson()
                ->timeout(20)
                ->post($cfg['base_url'] . '/Accounts/' . $cfg['account_sid'] . '/' . $ressource, $params);

            if (! $reponse->successful()) {
                $code = $reponse->json('code');
                $msg = $reponse->json('message') ?? $reponse->body();

                return ResultatEnvoi::echec('twilio', trim(($code ? "[{$code}] " : '') . mb_substr((string) $msg, 0, 300)));
            }

            return ResultatEnvoi::ok('twilio', $reponse->json('sid'), $reponse->json('status'));
        } catch (Throwable $e) {
            return ResultatEnvoi::echec('twilio', $e->getMessage());
        }
    }

    /**
     * Vérifie la signature X-Twilio-Signature d'un webhook.
     */
    public static function signatureValide(string $url, array $params, ?string $signature): bool
    {
        $token = (string) config('services.twilio.auth_token');
        if ($token === '' || ! $signature) {
            return false;
        }

        ksort($params);
        $donnees = $url;
        foreach ($params as $cle => $valeur) {
            $donnees .= $cle . (is_array($valeur) ? implode('', $valeur) : $valeur);
        }

        $attendu = base64_encode(hash_hmac('sha1', $donnees, $token, true));

        return hash_equals($attendu, $signature);
    }
}
