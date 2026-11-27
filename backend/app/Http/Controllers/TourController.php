<?php

namespace App\Http\Controllers;

use App\Models\Pot;
use App\Models\Tour;
use App\Services\AuditService;
use App\Services\Messages;
use App\Services\NotificationService;
use App\Services\PdfService;
use App\Services\PlanningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\URL;
use Illuminate\Validation\Rule;

/**
 * Objectif spécifique 3 — planification des tours de bénéfice, annonce au
 * bénéficiaire et preuve de remise du pot.
 */
class TourController extends Controller
{
    public function index(Pot $pot)
    {
        $this->autoriserPot($pot);
        PlanningService::synchroniser($pot);

        $tours = $pot->tours()->with('membre:id,nom,telephone,ordre_tour,archive')->orderBy('numero')->orderBy('id')->get();
        $echeance = $pot->echeanceCourante();

        return response()->json([
            'echeance_courante' => $echeance,
            'montant_tour' => PlanningService::montantTour($pot),
            'tours' => $tours->map(fn (Tour $t) => array_merge($t->toArray(), [
                'statut' => $t->verse_le ? 'verse' : ($echeance >= $t->numero ? 'a_verser' : 'a_venir'),
                'a_preuve' => (bool) $t->preuve_chemin,
            ])),
        ]);
    }

    public function annoncer(Tour $tour, NotificationService $notifications)
    {
        $this->autoriserTour($tour)->load('membre.pot', 'pot');
        [$texte, $vars] = Messages::annonceTour($tour->membre, $tour->pot, $tour, PlanningService::montantTour($tour->pot));
        $tentatives = $notifications->notifierMembre($tour->membre, 'tour', $texte, $vars);

        $tour->forceFill(['annonce_le' => now()])->save();
        AuditService::log('annonce_tour', "Annonce du tour n° {$tour->numero} à « {$tour->membre->nom} »", 'tours', $tour->id);

        $ok = collect($tentatives)->firstWhere('statut', 'envoye');

        return response()->json([
            'message' => $ok ? "Annonce envoyée par {$ok->canal}." : 'Échec : ' . collect($tentatives)->last()?->erreur,
            'envois' => $tentatives,
        ]);
    }

    /** La trésorière enregistre la remise du pot au bénéficiaire. */
    public function verser(Request $request, Tour $tour, NotificationService $notifications)
    {
        $this->autoriserTour($tour)->load('membre.pot', 'pot');
        abort_if($tour->verse_le !== null, 422, 'Ce tour a déjà été versé.');

        $data = $request->validate([
            'montant_verse' => ['required', 'integer', 'min:1'],
            'mode_versement' => ['required', Rule::in(['wave', 'orange_money', 'free_money', 'especes'])],
        ]);

        $tour->fill($data);
        $tour->verse_le = now();
        $tour->save();

        PdfService::genererPreuveVersement($tour);

        AuditService::log('versement_tour', "Remise du pot n° {$tour->numero} à « {$tour->membre->nom} » : "
            . Messages::fcfa($tour->montant_verse) . " ({$tour->mode_versement}). Attestation SHA-256 {$tour->preuve_empreinte}", 'tours', $tour->id);

        $lien = URL::temporarySignedRoute('versements.telecharger', now()->addDays(config('tontine.lien_recu_jours')), ['tour' => $tour->id]);
        [$texte, $vars] = Messages::versementTour($tour->membre, $tour->pot, $tour, $lien);
        $notifications->notifierMembre($tour->membre, 'tour', $texte, $vars, $lien);

        return response()->json($tour->fresh('membre'));
    }

    public function preuve(Tour $tour)
    {
        $this->autoriserTour($tour);
        abort_unless($tour->verse_le, 422, 'Ce tour n’a pas encore été versé.');

        return $this->pdf(PdfService::genererPreuveVersement($tour), "remise-pot-tour-{$tour->numero}-{$tour->membre_id}.pdf");
    }
}
