<?php

namespace App\Http\Controllers;

use App\Models\Membre;
use App\Models\Tour;
use App\Services\AuditService;
use App\Services\Messages;
use App\Services\PlanningService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * Messages prêts à être envoyés par le WhatsApp personnel de la trésorière
 * (gratuit, sans fournisseur). L'appli prépare le texte et, s'il y a lieu,
 * le PDF à joindre ; la trésorière appuie elle-même sur « Envoyer ».
 * L'ouverture du partage est inscrite au registre (pas la livraison, que
 * l'appli ne peut pas constater).
 */
class WhatsappManuelController extends Controller
{
    public function membre(Request $request, Membre $membre)
    {
        $this->autoriserMembre($membre)->load('pot', 'tour');
        $type = $request->validate(['type' => ['required', Rule::in(['rappel', 'participation'])]])['type'];
        $pot = $membre->pot;
        $s = $membre->situation();
        $pdf = null;
        $fichier = null;

        if ($type === 'participation') {
            $texte = "Bonjour {$membre->nom}, voici votre attestation de participation à la tontine « {$pot->nom} » : "
                . Messages::fcfa($s['montant_paye']) . ' payés' . ($s['reste_a_payer'] > 0 ? ', ' . Messages::fcfa($s['reste_a_payer']) . ' restant dus' : ', vous êtes à jour')
                . '. Le document PDF est joint à ce message.';
            $pdf = "/membres/{$membre->id}/attestation";
            $fichier = 'attestation-' . str($membre->nom)->slug() . '.pdf';
            $libelle = 'attestation de participation';
        } else {
            $montant = max(1, (int) $pot->montant);
            $reste = $s['reste_a_payer'] > 0 ? $s['reste_a_payer'] : $montant;
            if ($s['jours_retard'] > 0) {
                [$texte] = Messages::escalade($membre, $pot, $reste, $s['jours_retard']);
                $libelle = 'rappel urgent';
            } else {
                $echeance = $s['reste_a_payer'] > 0
                    ? $pot->dateEcheance(intdiv($s['montant_paye'], $montant) + 1)
                    : $pot->dateEcheance(min(max(1, $pot->nombreEcheances()), $s['echeances_echues'] + 1));
                [$texte] = Messages::rappel($membre, $pot, $reste, $echeance->format('d/m/Y'));
                $libelle = 'rappel';
            }
        }

        return $this->reponse($membre, $texte, $libelle, $pdf, $fichier, 'membres', $membre->id);
    }

    public function tour(Request $request, Tour $tour)
    {
        $this->autoriserTour($tour)->load('membre', 'pot');
        $type = $request->validate(['type' => ['required', Rule::in(['annonce', 'versement'])]])['type'];
        $pdf = null;
        $fichier = null;

        if ($type === 'versement') {
            abort_unless($tour->verse_le, 422, 'Ce tour n’a pas encore été versé.');
            $texte = "{$tour->membre->nom}, vous avez reçu " . Messages::fcfa((int) $tour->montant_verse)
                . " de la tontine « {$tour->pot->nom} » le {$tour->verse_le->format('d/m/Y')}. "
                . "L'attestation de remise est jointe à ce message. Vous devez continuer vos cotisations jusqu'à la fin du cycle.";
            $pdf = "/tours/{$tour->id}/preuve";
            $fichier = "remise-pot-tour-{$tour->numero}.pdf";
            $libelle = 'attestation de remise du pot';
        } else {
            [$texte] = Messages::annonceTour($tour->membre, $tour->pot, $tour, PlanningService::montantTour($tour->pot));
            $libelle = "annonce du tour n° {$tour->numero}";
        }

        return $this->reponse($tour->membre, $texte, $libelle, $pdf, $fichier, 'tours', $tour->id);
    }

    private function reponse(Membre $membre, string $texte, string $libelle, ?string $pdf, ?string $fichier, string $table, int $id)
    {
        AuditService::log('partage_whatsapp_manuel',
            "Ouverture du partage ({$libelle}) via le WhatsApp de la trésorière pour « {$membre->nom} »", $table, $id);

        return response()->json([
            'texte' => $texte,
            'telephone' => $membre->telephone,
            'pdf' => $pdf,
            'fichier' => $fichier,
        ]);
    }
}
