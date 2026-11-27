<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\Tresorier;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;

/**
 * Registre inaltérable (F5) : chaque écriture est horodatée, identifie son
 * auteur et contient l'empreinte de l'écriture précédente de la même
 * trésorière. Toute modification directe en base est donc détectable.
 */
class AuditService
{
    public static function log(
        string $action,
        string $description,
        ?string $table = null,
        ?int $ligneId = null,
        ?int $tresorierId = null,
        ?string $auteur = null,
    ): AuditLog {
        /** @var Tresorier|null $user */
        $user = Auth::user();
        $tresorierId ??= $user?->id;
        $auteur ??= $user ? $user->nomAffiche() : 'Système (automatique)';

        $verrou = Cache::lock('audit-chaine-' . ($tresorierId ?? 'systeme'), 10);

        return $verrou->block(5, function () use ($action, $description, $table, $ligneId, $tresorierId, $auteur) {
            return DB::transaction(function () use ($action, $description, $table, $ligneId, $tresorierId, $auteur) {
                $precedent = AuditLog::where('tresorier_id', $tresorierId)->orderByDesc('id')->value('signature_sha256');

                $log = new AuditLog([
                    'tresorier_id' => $tresorierId,
                    'action' => $action,
                    'auteur' => $auteur,
                    'description' => $description,
                    'table_affectee' => $table,
                    'ligne_id' => $ligneId,
                    'ip' => request()?->ip(),
                    'hash_precedent' => $precedent,
                    'horodatage' => now()->startOfSecond(),
                ]);

                $log->signature_sha256 = AuditLog::calculerSignature($log->donneesSignees());
                $log->save();

                return $log;
            });
        });
    }

    /**
     * Vérifie toute la chaîne d'une trésorière.
     */
    public static function verifier(int $tresorierId): array
    {
        $precedent = null;
        $resultats = [];
        $valides = 0;

        foreach (AuditLog::where('tresorier_id', $tresorierId)->orderBy('id')->cursor() as $log) {
            $signatureCalculee = AuditLog::calculerSignature($log->donneesSignees());
            $signatureOk = hash_equals($log->signature_sha256, $signatureCalculee);
            $chaineOk = $log->hash_precedent === $precedent;
            $ok = $signatureOk && $chaineOk;

            if ($ok) {
                $valides++;
            }

            $resultats[] = [
                'id' => $log->id,
                'valide' => $ok,
                'signature_ok' => $signatureOk,
                'chaine_ok' => $chaineOk,
                'message' => $ok ? 'Écriture intacte.' : (! $signatureOk
                    ? "Le contenu de l'écriture a été modifié après son enregistrement."
                    : "La chaîne est rompue : une écriture précédente a été supprimée ou modifiée."),
            ];

            $precedent = $log->signature_sha256;
        }

        $total = count($resultats);

        return [
            'integrite' => $valides === $total,
            'nombre_logs' => $total,
            'nombre_valides' => $valides,
            'nombre_alteres' => $total - $valides,
            'empreinte_finale' => $precedent,
            'message' => $valides === $total
                ? "Registre intact : les {$total} écritures sont authentiques et dans l'ordre."
                : ($total - $valides) . ' écriture(s) altérée(s) détectée(s).',
            'verification' => $resultats,
        ];
    }
}
