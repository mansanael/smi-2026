<?php

namespace App\Services;

use App\Models\Attestation;
use App\Models\AuditLog;
use App\Models\Cotisation;
use App\Models\Membre;
use App\Models\Tour;
use App\Models\Tresorier;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * Documents opposables (F7, F8) : reçus, attestations de participation,
 * attestations de remise du pot et export du registre. Chaque document
 * porte une empreinte SHA-256 des données certifiées et une URL publique
 * de vérification.
 */
class PdfService
{
    public static function empreinte(array $donnees): string
    {
        return hash('sha256', json_encode($donnees, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
    }

    public static function donneesRecu(Cotisation $c): array
    {
        return [
            'type' => 'recu',
            'reference' => $c->reference,
            'pot_id' => $c->pot_id,
            'membre_id' => $c->membre_id,
            'montant' => (int) $c->montant,
            'mode' => $c->mode_paiement,
            'date_paiement' => $c->date_paiement?->format('Y-m-d H:i:s'),
            'token_fournisseur' => $c->token_fournisseur,
        ];
    }

    /** Génère le reçu PDF, l'archive (F7) et renvoie son contenu. */
    public static function genererRecu(Cotisation $c): string
    {
        $c->loadMissing('membre', 'pot.tresorier');
        $empreinte = self::empreinte(self::donneesRecu($c));

        $pdf = Pdf::loadView('pdfs.recu', [
            'c' => $c,
            'membre' => $c->membre,
            'pot' => $c->pot,
            'tresoriere' => $c->pot->tresorier,
            'situation' => $c->membre->situation(),
            'empreinte' => $empreinte,
            'url_verification' => route('verifier', ['reference' => $c->reference]),
        ])->setPaper('a5')->output();

        $chemin = 'recus/' . $c->pot_id . '/' . $c->reference . '.pdf';
        Storage::disk('local')->put($chemin, $pdf);

        $c->forceFill(['recu_chemin' => $chemin, 'recu_empreinte' => $empreinte])->saveQuietly();

        return $pdf;
    }

    public static function contenuRecu(Cotisation $c): string
    {
        if ($c->recu_chemin && Storage::disk('local')->exists($c->recu_chemin)) {
            return Storage::disk('local')->get($c->recu_chemin);
        }

        return self::genererRecu($c);
    }

    /** @return array{0: string, 1: Attestation} */
    public static function attestationParticipation(Membre $membre, ?string $du = null, ?string $au = null): array
    {
        $membre->loadMissing('pot.tresorier', 'tour');
        $requete = $membre->cotisations()->where('statut', 'confirme');
        if ($du) {
            $requete->where('date_paiement', '>=', Carbon::parse($du)->startOfDay());
        }
        if ($au) {
            $requete->where('date_paiement', '<=', Carbon::parse($au)->endOfDay());
        }
        $cotisations = $requete->orderBy('date_paiement')->orderBy('id')->get();
        $situation = $membre->situation();

        $reference = 'ATT-' . now()->format('Ymd') . '-' . strtoupper(Str::random(6));
        $date = now()->startOfSecond();
        $donnees = Attestation::donnees($reference, $membre->id, $membre->pot_id,
            $du ? Carbon::parse($du)->toDateString() : null, $au ? Carbon::parse($au)->toDateString() : null,
            $cotisations->pluck('montant', 'reference')->all(), $date->format('Y-m-d H:i:s'));
        $empreinte = self::empreinte($donnees);

        $attestation = Attestation::create([
            'reference' => $reference,
            'membre_id' => $membre->id,
            'pot_id' => $membre->pot_id,
            'du' => $donnees['du'],
            'au' => $donnees['au'],
            'total' => $donnees['total'],
            'nombre_versements' => $cotisations->count(),
            'references' => $cotisations->pluck('reference')->all(),
            'empreinte' => $empreinte,
            'editee_le' => $date,
        ]);

        $pdf = Pdf::loadView('pdfs.attestation', [
            'membre' => $membre,
            'pot' => $membre->pot,
            'tresoriere' => $membre->pot->tresorier,
            'cotisations' => $cotisations,
            'situation' => $situation,
            'attestation' => $attestation,
            'empreinte' => $empreinte,
            'url_verification' => route('verifier', ['reference' => $reference]),
            'date' => $date,
        ])->output();

        return [$pdf, $attestation];
    }

    public static function donneesVersement(Tour $tour): array
    {
        return [
            'type' => 'versement_tour',
            'tour_id' => $tour->id,
            'pot_id' => $tour->pot_id,
            'membre_id' => $tour->membre_id,
            'numero' => $tour->numero,
            'montant' => (int) $tour->montant_verse,
            'mode' => $tour->mode_versement,
            'verse_le' => $tour->verse_le?->format('Y-m-d H:i:s'),
        ];
    }

    /** Attestation de remise du pot au bénéficiaire (preuve en cas de fuite après le tour). */
    public static function genererPreuveVersement(Tour $tour): string
    {
        $tour->loadMissing('membre', 'pot.tresorier');
        $empreinte = self::empreinte(self::donneesVersement($tour));

        $pdf = Pdf::loadView('pdfs.versement', [
            'tour' => $tour,
            'membre' => $tour->membre,
            'pot' => $tour->pot,
            'tresoriere' => $tour->pot->tresorier,
            'restant' => max(0, ($tour->pot->nombreEcheances() * $tour->pot->montant) - $tour->membre->totalPaye()),
            'empreinte' => $empreinte,
            'url_verification' => route('verifier', ['reference' => 'TOUR-' . $tour->id]),
        ])->setPaper('a5')->output();

        $chemin = 'versements/' . $tour->pot_id . '/tour-' . $tour->id . '.pdf';
        Storage::disk('local')->put($chemin, $pdf);
        $tour->forceFill(['preuve_chemin' => $chemin, 'preuve_empreinte' => $empreinte])->saveQuietly();

        return $pdf;
    }

    public static function registre(Tresorier $tresorier, array $verification): string
    {
        $logs = AuditLog::where('tresorier_id', $tresorier->id)->orderBy('id')->get();

        return Pdf::loadView('pdfs.registre', [
            'logs' => $logs,
            'tresoriere' => $tresorier,
            'verification' => $verification,
            'date' => now(),
        ])->setPaper('a4', 'landscape')->output();
    }
}
