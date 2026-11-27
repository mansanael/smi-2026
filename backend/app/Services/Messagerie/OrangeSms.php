<?php

namespace App\Services\Messagerie;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * API SMS Orange Sénégal (2-legged OAuth v3).
 * Prérequis : application créée sur developer.orange.com, API « SMS Senegal »
 * associée et bundle SMS acheté.
 */
class OrangeSms implements SmsDriver
{
    public function nom(): string
    {
        return 'orange';
    }

    public function envoyer(string $telephone, string $message, ?string $urlStatut = null): ResultatEnvoi
    {
        $cfg = config('services.orange_sms');

        if (empty($cfg['client_id']) || empty($cfg['client_secret']) || empty($cfg['sender_address'])) {
            throw new FournisseurNonConfigure('API SMS Orange non configurée (ORANGE_SMS_CLIENT_ID, ORANGE_SMS_CLIENT_SECRET, ORANGE_SMS_SENDER_ADDRESS).');
        }

        try {
            $token = $this->jeton($cfg);
            $expediteur = 'tel:' . $cfg['sender_address'];

            $corps = [
                'outboundSMSMessageRequest' => array_filter([
                    'address' => 'tel:' . $telephone,
                    'senderAddress' => $expediteur,
                    'senderName' => $cfg['sender_name'] ?: null,
                    'outboundSMSTextMessage' => ['message' => $message],
                ]),
            ];

            $reponse = Http::withToken($token)
                ->acceptJson()
                ->timeout(20)
                ->post($cfg['base_url'] . '/outbound/' . rawurlencode($expediteur) . '/requests', $corps);

            if ($reponse->status() === 401) {
                Cache::forget('orange_sms_token');
            }

            if (! $reponse->successful()) {
                $detail = $reponse->json('requestError.serviceException.text')
                    ?? $reponse->json('requestError.policyException.text')
                    ?? $reponse->json('message')
                    ?? $reponse->body();

                return ResultatEnvoi::echec('orange', 'HTTP ' . $reponse->status() . ' : ' . mb_substr((string) $detail, 0, 300));
            }

            $ressource = (string) $reponse->json('outboundSMSMessageRequest.resourceURL', '');

            return ResultatEnvoi::ok('orange', $ressource !== '' ? basename($ressource) : null, 'sent');
        } catch (Throwable $e) {
            return ResultatEnvoi::echec('orange', $e->getMessage());
        }
    }

    private function jeton(array $cfg): string
    {
        return Cache::remember('orange_sms_token', now()->addMinutes(55), function () use ($cfg) {
            $reponse = Http::asForm()
                ->withHeaders([
                    'Authorization' => 'Basic ' . base64_encode($cfg['client_id'] . ':' . $cfg['client_secret']),
                    'Accept' => 'application/json',
                ])
                ->timeout(20)
                ->post($cfg['token_url'], ['grant_type' => 'client_credentials']);

            $reponse->throw();

            return (string) $reponse->json('access_token');
        });
    }
}
