<?php

namespace App\Console\Commands;

use App\Models\Cotisation;
use App\Services\PaiementService;
use Illuminate\Console\Command;
use Throwable;

class VerifierPaiements extends Command
{
    protected $signature = 'tontine:verifier-paiements';

    protected $description = "Interroge l'agrégateur pour les paiements Mobile Money en attente (filet de sécurité des IPN)";

    public function handle(PaiementService $paiements): int
    {
        $enAttente = Cotisation::with('membre.pot', 'pot')
            ->where('statut', 'en_attente')
            ->whereNotNull('token_fournisseur')
            ->where('created_at', '>', now()->subDays(2))
            ->where('updated_at', '<', now()->subMinutes(2))
            ->limit(200)->get();

        $confirmes = 0;
        foreach ($enAttente as $c) {
            try {
                if ($paiements->synchroniser($c)->statut === 'confirme') {
                    $confirmes++;
                }
                $c->touch();
            } catch (Throwable $e) {
                $this->warn("{$c->reference} : {$e->getMessage()}");
            }
        }

        // Au-delà de 48 h, un lien non payé est expiré chez l'agrégateur
        Cotisation::where('statut', 'en_attente')->whereNotNull('token_fournisseur')
            ->where('created_at', '<=', now()->subDays(2))->update(['statut' => 'annule', 'note' => 'Lien expiré (48 h)']);

        $this->info("{$enAttente->count()} paiement(s) vérifié(s), {$confirmes} confirmé(s).");

        return self::SUCCESS;
    }
}
