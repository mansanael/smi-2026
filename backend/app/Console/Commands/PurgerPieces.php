<?php

namespace App\Console\Commands;

use App\Models\Pot;
use App\Services\AuditService;
use App\Services\FichierChiffre;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Durée de conservation (loi n° 2008-12, principe de limitation) : les pièces
 * d'identité et photos des membres sont détruites automatiquement lorsque le
 * pot est archivé depuis plus de CONSERVATION_PIECES_MOIS mois (12 par défaut).
 * Exception (motif légitime) : un membre qui a reçu son tour et doit encore
 * de l'argent garde ses pièces jusqu'au règlement. Chaque destruction est
 * inscrite au registre de la trésorière.
 */
class PurgerPieces extends Command
{
    protected $signature = 'tontine:purger-pieces';

    protected $description = "Détruit les pièces d'identité et photos des pots archivés depuis plus d'un an";

    public function handle(): int
    {
        $mois = (int) config('tontine.conservation_pieces_mois', 12);
        $limite = now()->subMonths($mois);
        $total = 0;

        $pots = Pot::where('archive', true)->whereNotNull('archive_le')->where('archive_le', '<=', $limite)->get();

        foreach ($pots as $pot) {
            foreach ($pot->membres()->with(['documents', 'tour'])->get() as $membre) {
                if ($membre->documents->isEmpty() && ! $membre->photo) {
                    continue;
                }
                if ($membre->tour?->verse_le && $membre->situation()['reste_a_payer'] > 0) {
                    continue; // dette en cours : conservation justifiée
                }

                $nb = 0;
                DB::transaction(function () use ($membre, &$nb) {
                    foreach ($membre->documents as $doc) {
                        FichierChiffre::supprimer($doc->chemin_fichier);
                        $doc->delete();
                        $nb++;
                    }
                    if ($membre->photo) {
                        FichierChiffre::supprimer($membre->photo);
                        $membre->forceFill(['photo' => null])->save();
                        $nb++;
                    }
                });

                AuditService::log('purge_conservation',
                    "Durée de conservation atteinte ({$mois} mois après l'archivage du pot « {$pot->nom} ») : {$nb} pièce(s) de « {$membre->nom} » détruite(s)",
                    'membres', $membre->id, $pot->tresorier_id, 'Système (automatique)');
                $total += $nb;
            }
        }

        $this->info("{$total} pièce(s) détruite(s).");

        return self::SUCCESS;
    }
}
