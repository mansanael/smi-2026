<?php

namespace App\Http\Controllers;

use App\Models\Cotisation;
use App\Models\NotificationEnvoyee;
use App\Services\Messagerie\Twilio;
use App\Services\NotificationService;
use App\Services\PaiementService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Notifications serveur à serveur : IPN des agrégateurs de paiement et
 * accusés de livraison Twilio. Les membres ne voient jamais ces URL.
 */
class WebhookController extends Controller
{
    public function paydunya(Request $request, PaiementService $paiements)
    {
        return $this->traiterIpn('paydunya', $request, $paiements);
    }

    public function paytech(Request $request, PaiementService $paiements)
    {
        return $this->traiterIpn('paytech', $request, $paiements);
    }

    private function traiterIpn(string $fournisseur, Request $request, PaiementService $paiements)
    {
        try {
            $ipn = $paiements->passerelle($fournisseur)->lireIpn($request);
        } catch (Throwable $e) {
            Log::error("IPN {$fournisseur} illisible", ['erreur' => $e->getMessage()]);

            return response('IPN KO', 500);
        }

        if ($ipn === null) {
            Log::warning("IPN {$fournisseur} rejeté : signature invalide", ['ip' => $request->ip()]);

            return response('IPN KO signature', 403);
        }

        $c = Cotisation::with('membre.pot', 'pot')
            ->where('fournisseur', $fournisseur)
            ->where(fn ($q) => $q->where('reference', $ipn['reference'] ?? '')->orWhere('token_fournisseur', $ipn['token'] ?? '__'))
            ->first();

        if (! $c) {
            Log::warning("IPN {$fournisseur} : paiement inconnu", ['reference' => $ipn['reference'], 'token' => $ipn['token']]);

            return response('IPN KO inconnu', 404);
        }

        $paiements->appliquerStatut($c, $ipn['statut'], $ipn['telephone'], $ipn['brut']);

        return response('IPN OK');
    }

    /** Accusé de livraison Twilio (WhatsApp, SMS, appel). Route signée. */
    public function twilioStatut(Request $request, NotificationEnvoyee $notification, NotificationService $service)
    {
        if (! Twilio::signatureValide($request->fullUrl(), $request->post(), $request->header('X-Twilio-Signature'))) {
            return response('signature', 403);
        }

        $statut = strtolower((string) ($request->input('MessageStatus') ?? $request->input('CallStatus') ?? ''));
        $erreur = $request->input('ErrorCode') ? '[' . $request->input('ErrorCode') . '] ' . $request->input('ErrorMessage', '') : null;

        $notification->forceFill([
            'statut_livraison' => $statut ?: $notification->statut_livraison,
            'statut' => in_array($statut, ['failed', 'undelivered', 'busy', 'no-answer', 'canceled'], true) ? 'echec' : $notification->statut,
            'erreur' => $erreur ?? $notification->erreur,
        ])->save();

        if ($notification->canal === 'whatsapp' && in_array($statut, ['failed', 'undelivered'], true)) {
            $service->replierSurSms($notification);
        }

        return response('', 204);
    }
}
