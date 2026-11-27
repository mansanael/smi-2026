<?php

namespace App\Services\Paiement;

use App\Models\Cotisation;
use App\Services\Messagerie\FournisseurNonConfigure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * PayDunya — API HTTP/JSON « checkout-invoice » en production.
 * Chaque lien est restreint au canal choisi (Wave, Orange Money ou Free Money).
 */
class PayDunya implements PasserelleMobileMoney
{
    public function nom(): string
    {
        return 'paydunya';
    }

    private function cfg(): array
    {
        $cfg = config('services.paydunya');
        if (empty($cfg['master_key']) || empty($cfg['private_key']) || empty($cfg['token'])) {
            throw new FournisseurNonConfigure('PayDunya non configuré (PAYDUNYA_MASTER_KEY, PAYDUNYA_PRIVATE_KEY, PAYDUNYA_TOKEN).');
        }

        return $cfg;
    }

    private function client(array $cfg)
    {
        return Http::withHeaders([
            'PAYDUNYA-MASTER-KEY' => $cfg['master_key'],
            'PAYDUNYA-PRIVATE-KEY' => $cfg['private_key'],
            'PAYDUNYA-TOKEN' => $cfg['token'],
        ])->acceptJson()->asJson()->timeout(30);
    }

    public function creerPaiement(Cotisation $c): array
    {
        $cfg = $this->cfg();
        $canal = $cfg['channels'][$c->mode_paiement] ?? null;

        $corps = [
            'invoice' => [
                'total_amount' => (int) $c->montant,
                'description' => "Cotisation {$c->reference} — {$c->membre->nom} — tontine « {$c->pot->nom} »",
                'items' => [
                    'item_0' => [
                        'name' => "Cotisation tontine {$c->pot->nom}",
                        'quantity' => 1,
                        'unit_price' => (string) $c->montant,
                        'total_price' => (string) $c->montant,
                        'description' => $c->membre->nom,
                    ],
                ],
                'channels' => $canal ? [$canal] : null,
            ],
            'store' => array_filter([
                'name' => $cfg['store_name'],
                'phone' => $cfg['store_phone'] ?: null,
                'website_url' => config('tontine.frontend_url'),
            ]),
            'custom_data' => [
                'reference' => $c->reference,
                'cotisation_id' => $c->id,
            ],
            'actions' => [
                'callback_url' => route('webhooks.paydunya'),
                'return_url' => route('paiement.retour', ['reference' => $c->reference]),
                'cancel_url' => route('paiement.retour', ['reference' => $c->reference, 'annule' => 1]),
            ],
        ];
        $corps['invoice'] = array_filter($corps['invoice'], fn ($v) => $v !== null);

        $reponse = $this->client($cfg)->post($cfg['base_url'] . '/checkout-invoice/create', $corps);
        $json = $reponse->json() ?? [];

        if (! $reponse->successful() || ($json['response_code'] ?? null) !== '00' || empty($json['token'])) {
            throw new ErreurPaiement('PayDunya a refusé la création du paiement : '
                . ($json['response_text'] ?? $json['description'] ?? ('HTTP ' . $reponse->status())));
        }

        return [
            'lien' => (string) $json['response_text'], // URL de la page de paiement
            'token' => (string) $json['token'],
            'brut' => $json,
        ];
    }

    public function verifierStatut(Cotisation $c): string
    {
        $cfg = $this->cfg();
        $reponse = $this->client($cfg)->get($cfg['base_url'] . '/checkout-invoice/confirm/' . $c->token_fournisseur);

        return $this->traduireStatut($reponse->json('status'));
    }

    public function lireIpn(Request $request): ?array
    {
        $cfg = $this->cfg();
        $data = $request->input('data', []);
        if (! is_array($data)) {
            $data = json_decode((string) $data, true) ?: [];
        }

        $hash = (string) ($data['hash'] ?? '');
        if ($hash === '' || ! hash_equals(hash('sha512', $cfg['master_key']), strtolower($hash))) {
            return null;
        }

        $token = $data['invoice']['token'] ?? null;
        $statut = $this->traduireStatut($data['status'] ?? null);

        // Double vérification auprès de PayDunya avant de valider un paiement.
        if ($statut === 'confirme' && $token) {
            $statut = $this->traduireStatut(
                $this->client($cfg)->get($cfg['base_url'] . '/checkout-invoice/confirm/' . $token)->json('status')
            );
        }

        return [
            'reference' => $data['custom_data']['reference'] ?? null,
            'token' => $token,
            'statut' => $statut,
            'telephone' => $data['customer']['phone'] ?? null,
            'brut' => $data,
        ];
    }

    private function traduireStatut(?string $statut): string
    {
        return match ($statut) {
            'completed' => 'confirme',
            'cancelled' => 'annule',
            'failed' => 'echoue',
            default => 'en_attente',
        };
    }
}
