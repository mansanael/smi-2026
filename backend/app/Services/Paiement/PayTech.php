<?php

namespace App\Services\Paiement;

use App\Models\Cotisation;
use App\Services\Messagerie\FournisseurNonConfigure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;

/**
 * PayTech (Intech) — request-payment en environnement « prod ».
 */
class PayTech implements PasserelleMobileMoney
{
    public function nom(): string
    {
        return 'paytech';
    }

    private function cfg(): array
    {
        $cfg = config('services.paytech');
        if (empty($cfg['api_key']) || empty($cfg['api_secret'])) {
            throw new FournisseurNonConfigure('PayTech non configuré (PAYTECH_API_KEY, PAYTECH_API_SECRET).');
        }

        return $cfg;
    }

    private function client(array $cfg)
    {
        return Http::withHeaders([
            'API_KEY' => $cfg['api_key'],
            'API_SECRET' => $cfg['api_secret'],
        ])->acceptJson()->asJson()->timeout(30);
    }

    public function creerPaiement(Cotisation $c): array
    {
        $cfg = $this->cfg();

        $reponse = $this->client($cfg)->post($cfg['base_url'] . '/payment/request-payment', [
            'item_name' => "Cotisation tontine {$c->pot->nom}",
            'item_price' => (int) $c->montant,
            'currency' => 'XOF',
            'ref_command' => $c->reference,
            'command_name' => "Cotisation {$c->reference} — {$c->membre->nom}",
            'env' => 'prod',
            'ipn_url' => route('webhooks.paytech'),
            'success_url' => route('paiement.retour', ['reference' => $c->reference]),
            'cancel_url' => route('paiement.retour', ['reference' => $c->reference, 'annule' => 1]),
            'custom_field' => json_encode(['reference' => $c->reference, 'cotisation_id' => $c->id]),
            'target_payment' => $cfg['target'][$c->mode_paiement] ?? null,
        ]);

        $json = $reponse->json() ?? [];
        $lien = $json['redirect_url'] ?? $json['redirectUrl'] ?? null;

        if (! $reponse->successful() || (int) ($json['success'] ?? 0) !== 1 || ! $lien) {
            throw new ErreurPaiement('PayTech a refusé la création du paiement : '
                . ($json['message'] ?? ('HTTP ' . $reponse->status())));
        }

        return ['lien' => (string) $lien, 'token' => (string) ($json['token'] ?? ''), 'brut' => $json];
    }

    public function verifierStatut(Cotisation $c): string
    {
        $cfg = $this->cfg();
        $json = $this->client($cfg)
            ->get($cfg['base_url'] . '/payment/get-status', ['token_payment' => $c->token_fournisseur])
            ->json() ?? [];

        $statut = strtolower((string) (
            data_get($json, 'payment.status') ?? data_get($json, 'status') ?? data_get($json, 'state') ?? ''
        ));

        return match (true) {
            in_array($statut, ['completed', 'complete', 'success', 'paid', 'sale_complete'], true) => 'confirme',
            in_array($statut, ['canceled', 'cancelled', 'sale_canceled'], true) => 'annule',
            in_array($statut, ['failed', 'error'], true) => 'echoue',
            default => 'en_attente',
        };
    }

    public function lireIpn(Request $request): ?array
    {
        $cfg = $this->cfg();

        $cleOk = hash_equals(hash('sha256', $cfg['api_key']), (string) $request->input('api_key_sha256'))
            && hash_equals(hash('sha256', $cfg['api_secret']), (string) $request->input('api_secret_sha256'));

        if (! $cleOk && $request->filled('hmac_compute')) {
            $ref = (string) $request->input('ref_command');
            foreach (array_filter([$request->input('final_item_price'), $request->input('item_price')]) as $prix) {
                $attendu = hash_hmac('sha256', "{$prix}|{$ref}|{$cfg['api_key']}", $cfg['api_secret']);
                if (hash_equals($attendu, (string) $request->input('hmac_compute'))) {
                    $cleOk = true;
                    break;
                }
            }
        }

        if (! $cleOk) {
            return null;
        }

        $statut = match ($request->input('type_event')) {
            'sale_complete' => 'confirme',
            'sale_canceled' => 'annule',
            default => 'en_attente',
        };

        return [
            'reference' => $request->input('ref_command'),
            'token' => $request->input('token'),
            'statut' => $statut,
            'telephone' => $request->input('client_phone'),
            'brut' => $request->except(['api_key_sha256', 'api_secret_sha256', 'hmac_compute']),
        ];
    }
}
