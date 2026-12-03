<?php

namespace App\Http\Controllers;

use App\Models\Membre;
use App\Models\NotificationEnvoyee;
use App\Services\AuditService;
use App\Services\Messages;
use App\Services\NotificationService;
use Illuminate\Http\Request;

/**
 * F6 — Rappels WhatsApp (repli SMS) et escalade par appel vocal.
 */
class NotificationController extends Controller
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function index(Request $request)
    {
        $request->validate(['membre_id' => ['nullable', 'integer'], 'pot_id' => ['nullable', 'integer']]);

        $liste = NotificationEnvoyee::with('membre:id,nom,pot_id')
            ->where('tresorier_id', $request->user()->id)
            ->when($request->filled('membre_id'), fn ($q) => $q->where('membre_id', $request->integer('membre_id')))
            ->when($request->filled('pot_id'), fn ($q) => $q->whereHas('membre', fn ($m) => $m->where('pot_id', $request->integer('pot_id'))))
            ->latest('id')->limit(300)->get();

        return response()->json($liste);
    }

    public function rappel(Request $request)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'integer', 'exists:membres,id'],
            'urgence' => ['sometimes', 'boolean'],
        ]);
        $membre = $this->autoriserMembre(Membre::with('pot', 'tour')->findOrFail($data['membre_id']));
        $s = $membre->situation();
        $pot = $membre->pot;

        $reste = $s['reste_a_payer'] > 0 ? $s['reste_a_payer'] : (int) $pot->montant;
        $echeance = $s['reste_a_payer'] > 0
            ? $pot->dateEcheance(intdiv($s['montant_paye'], max(1, $pot->montant)) + 1)
            : $pot->dateEcheance(min($pot->nombreEcheances(), $s['echeances_echues'] + 1));

        $urgent = $request->boolean('urgence');
        [$texte, $vars] = $urgent && $s['jours_retard'] > 0
            ? Messages::escalade($membre, $pot, $reste, $s['jours_retard'])
            : Messages::rappel($membre, $pot, $reste, $echeance->format('d/m/Y'));

        $tentatives = $this->notifications->notifierMembre($membre, $urgent ? 'escalade' : 'rappel', $texte, $vars, null, $urgent);

        AuditService::log('envoi_rappel', ($urgent ? 'Rappel URGENT' : 'Rappel') . " envoyé à « {$membre->nom} » ("
            . collect($tentatives)->map(fn ($n) => "{$n->canal} : {$n->statut}")->implode(', ') . ')', 'membres', $membre->id);

        return $this->reponse($tentatives);
    }

    public function appel(Request $request)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'integer', 'exists:membres,id'],
            'message' => ['nullable', 'string', 'max:500'],
        ]);
        $membre = $this->autoriserMembre(Membre::with('pot', 'tour')->findOrFail($data['membre_id']));
        $texte = $data['message'] ?? null ?: Messages::appelVocal($membre, $membre->pot, max($membre->situation()['reste_a_payer'], 0));

        $n = $this->notifications->appelerMembre($membre, $texte);
        AuditService::log('escalade_appel', "Appel vocal d'escalade à « {$membre->nom} » : {$n->statut}", 'membres', $membre->id);

        return $this->reponse([$n]);
    }

    /**
     * Appel passé par la trésorière depuis son propre téléphone (gratuit,
     * sans fournisseur) : l'application ouvre le numéroteur et trace l'appel.
     */
    public function appelManuel(Request $request)
    {
        $data = $request->validate(['membre_id' => ['required', 'integer', 'exists:membres,id']]);
        $membre = $this->autoriserMembre(Membre::with('pot', 'tour')->findOrFail($data['membre_id']));
        $s = $membre->situation();
        AuditService::log('appel_manuel', "Appel téléphonique de la trésorière à « {$membre->nom} » (reste à payer : "
            . number_format(max($s['reste_a_payer'], 0), 0, ',', ' ') . ' FCFA'
            . ($s['jours_retard'] > 0 ? ", {$s['jours_retard']} j de retard" : '') . ')', 'membres', $membre->id);

        return response()->json(['message' => 'Appel noté dans le registre.', 'telephone' => $membre->telephone]);
    }

    private function reponse(array $tentatives)
    {
        $ok = collect($tentatives)->firstWhere('statut', 'envoye');
        $noms = ['whatsapp' => 'WhatsApp', 'sms' => 'SMS', 'appel' => 'appel vocal'];

        return response()->json([
            'message' => $ok ? 'Envoyé par ' . $noms[$ok->canal] . '.' : 'Échec de l’envoi : ' . (collect($tentatives)->last()?->erreur ?? 'inconnu'),
            'succes' => (bool) $ok,
            'envois' => $tentatives,
        ], $ok ? 200 : 502);
    }
}
