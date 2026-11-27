<?php

namespace App\Http\Controllers;

use App\Models\Cotisation;
use App\Models\Tour;
use App\Services\PdfService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;

/**
 * Pages publiques destinées aux membres (aucune installation, aucun compte) :
 * retour après paiement, téléchargement du reçu par lien signé et
 * vérification de l'authenticité d'un document.
 */
class PublicController extends Controller
{
    public function retourPaiement(Request $request, string $reference)
    {
        $c = Cotisation::with('pot', 'membre')->where('reference', $reference)->first();
        abort_unless($c, 404);

        return view('public.retour', ['c' => $c, 'annule' => $request->boolean('annule')]);
    }

    public function recu(string $reference)
    {
        $c = Cotisation::where('reference', $reference)->where('statut', 'confirme')->firstOrFail();

        return $this->pdf(PdfService::contenuRecu($c), "recu-{$reference}.pdf", true);
    }

    public function versement(Tour $tour)
    {
        abort_unless($tour->verse_le, 404);
        $contenu = $tour->preuve_chemin && Storage::disk('local')->exists($tour->preuve_chemin)
            ? Storage::disk('local')->get($tour->preuve_chemin)
            : PdfService::genererPreuveVersement($tour);

        return $this->pdf($contenu, "remise-pot-{$tour->id}.pdf", true);
    }

    /** Vérification publique : tout tiers (police, huissier) peut contrôler un document. */
    public function verifier(string $reference)
    {
        $document = null;

        if (preg_match('/^TOUR-(\d+)$/', $reference, $m)) {
            $tour = Tour::with('membre', 'pot.tresorier')->whereKey($m[1])->whereNotNull('verse_le')->first();
            if ($tour) {
                $document = [
                    'type' => 'Attestation de remise du pot',
                    'reference' => $reference,
                    'tontine' => $tour->pot->nom,
                    'beneficiaire' => $this->initiales($tour->membre->nom),
                    'montant' => $tour->montant_verse,
                    'date' => $tour->verse_le,
                    'empreinte' => PdfService::empreinte(PdfService::donneesVersement($tour)),
                    'empreinte_enregistree' => $tour->preuve_empreinte,
                    'tresoriere' => $tour->pot->tresorier->nomAffiche(),
                ];
            }
        } else {
            $c = Cotisation::with('membre', 'pot.tresorier')->where('reference', $reference)->where('statut', 'confirme')->first();
            if ($c) {
                $document = [
                    'type' => 'Reçu de cotisation',
                    'reference' => $reference,
                    'tontine' => $c->pot->nom,
                    'beneficiaire' => $this->initiales($c->membre->nom),
                    'montant' => $c->montant,
                    'mode' => $c->libelleMode(),
                    'date' => $c->date_paiement,
                    'empreinte' => PdfService::empreinte(PdfService::donneesRecu($c)),
                    'empreinte_enregistree' => $c->recu_empreinte,
                    'tresoriere' => $c->pot->tresorier->nomAffiche(),
                ];
            }
        }

        return view('public.verifier', ['reference' => $reference, 'document' => $document]);
    }

    private function initiales(string $nom): string
    {
        return collect(preg_split('/\s+/', trim($nom)))->map(fn ($p) => mb_strtoupper(mb_substr($p, 0, 1)) . '.')->implode(' ');
    }
}
