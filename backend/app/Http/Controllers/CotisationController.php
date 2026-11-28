<?php

namespace App\Http\Controllers;

use App\Models\Cotisation;
use App\Models\Membre;
use App\Services\AuditService;
use App\Services\Messagerie\FournisseurNonConfigure;
use App\Services\Messages;
use App\Services\Paiement\ErreurPaiement;
use App\Services\PaiementService;
use App\Services\PdfService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * F4 — Encaissement : liens / QR Mobile Money réels et saisie des espèces.
 */
class CotisationController extends Controller
{
    public function __construct(private readonly PaiementService $paiements)
    {
    }

    public function index(Request $request)
    {
        $request->validate([
            'pot_id' => ['nullable', 'integer'],
            'membre_id' => ['nullable', 'integer'],
            'statut' => ['nullable', Rule::in(['en_attente', 'confirme', 'echoue', 'annule'])],
        ]);

        $cotisations = Cotisation::with(['membre:id,nom,telephone', 'pot:id,nom'])
            ->whereHas('pot', fn ($q) => $q->where('tresorier_id', $request->user()->id))
            ->when($request->filled('pot_id'), fn ($q) => $q->where('pot_id', $request->integer('pot_id')))
            ->when($request->filled('membre_id'), fn ($q) => $q->where('membre_id', $request->integer('membre_id')))
            ->when($request->filled('statut'), fn ($q) => $q->where('statut', $request->input('statut')))
            ->latest('id')->limit(500)->get();

        return response()->json([
            'total_confirme' => (int) $cotisations->where('statut', 'confirme')->sum('montant'),
            'nombre' => $cotisations->count(),
            'fournisseur' => config('tontine.paiement_fournisseur'),
            'cotisations' => $cotisations,
        ]);
    }

    public function creerLien(Request $request)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'integer', 'exists:membres,id'],
            'mode_paiement' => ['required', Rule::in(Cotisation::MODES_MOBILE)],
            'montant' => ['required', 'integer', 'min:100'],
            'envoyer' => ['sometimes', 'boolean'],
        ]);

        $membre = $this->autoriserMembre(Membre::with('pot')->findOrFail($data['membre_id']));

        try {
            $c = $this->paiements->creerLien($membre, $data['montant'], $data['mode_paiement'], $request->boolean('envoyer'));
        } catch (FournisseurNonConfigure $e) {
            Log::critical($e->getMessage());

            return response()->json(['message' => "Le paiement Mobile Money n'est pas configuré sur le serveur (clés de l'agrégateur manquantes)."], 503);
        } catch (ErreurPaiement $e) {
            return response()->json(['message' => $e->getMessage()], 502);
        } catch (Throwable $e) {
            Log::error('Création lien paiement', ['erreur' => $e->getMessage()]);

            return response()->json(['message' => "L'agrégateur de paiement ne répond pas. Réessayez dans un instant."], 502);
        }

        return response()->json($c->load('membre:id,nom,telephone', 'pot:id,nom'), 201);
    }

    public function envoyerLien(Cotisation $cotisation)
    {
        $this->autoriserCotisation($cotisation);
        abort_unless($cotisation->statut === 'en_attente' && $cotisation->lien_paiement, 422, 'Ce paiement n’est plus en attente.');

        $tentatives = $this->paiements->envoyerLien($cotisation);
        AuditService::log('envoi_lien_paiement', "Lien {$cotisation->reference} envoyé à « {$cotisation->membre->nom} »", 'cotisations', $cotisation->id);

        return response()->json(['message' => $this->resumeEnvoi($tentatives), 'envois' => $tentatives]);
    }

    public function especes(Request $request)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'integer', 'exists:membres,id'],
            'montant' => ['required', 'integer', 'min:100'],
            'date_paiement' => ['nullable', 'date', 'before_or_equal:now'],
            'note' => ['nullable', 'string', 'max:500'],
        ]);

        $membre = $this->autoriserMembre(Membre::with('pot')->findOrFail($data['membre_id']));
        $date = isset($data['date_paiement']) ? Carbon::parse($data['date_paiement'])->setTimeFrom(now()) : null;

        $c = $this->paiements->enregistrerEspeces($membre, $data['montant'], $date, $data['note'] ?? null);

        return response()->json($c->load('membre:id,nom,telephone', 'pot:id,nom'), 201);
    }

    /** Interroge l'agrégateur pour connaître l'état réel d'un paiement en attente. */
    public function synchroniser(Cotisation $cotisation)
    {
        $this->autoriserCotisation($cotisation);

        try {
            $c = $this->paiements->synchroniser($cotisation);
        } catch (Throwable $e) {
            return response()->json(['message' => "Impossible d'interroger l'agrégateur : " . $e->getMessage()], 502);
        }

        $messages = [
            'confirme' => 'Paiement confirmé par l’opérateur. Reçu envoyé au membre.',
            'en_attente' => 'Le membre n’a pas encore payé.',
            'annule' => 'Le paiement a été annulé.',
            'echoue' => 'Le paiement a échoué.',
        ];

        return response()->json(['message' => $messages[$c->statut] ?? $c->statut, 'cotisation' => $c->load('membre:id,nom', 'pot:id,nom')]);
    }

    public function annuler(Cotisation $cotisation)
    {
        $this->autoriserCotisation($cotisation);
        abort_unless($cotisation->statut === 'en_attente', 422, 'Seul un paiement en attente peut être annulé.');

        $cotisation->forceFill(['statut' => 'annule'])->save();
        AuditService::log('annulation_lien', "Lien {$cotisation->reference} annulé par la trésorière", 'cotisations', $cotisation->id);

        return response()->json($cotisation);
    }

    public function recu(Cotisation $cotisation)
    {
        $this->autoriserCotisation($cotisation);
        abort_unless($cotisation->statut === 'confirme', 422, 'Le reçu n’existe que pour un paiement confirmé.');

        return $this->pdf(PdfService::contenuRecu($cotisation), "recu-{$cotisation->reference}.pdf");
    }

    /**
     * Texte du reçu pour un partage manuel par le WhatsApp de la trésorière
     * (gratuit, sans fournisseur). Le lien PDF n'est inclus que si le serveur
     * est en ligne (APP_URL en https) : sinon le PDF est joint au message.
     */
    public function partage(Cotisation $cotisation)
    {
        $this->autoriserCotisation($cotisation)->load('membre.pot', 'pot');
        abort_unless($cotisation->statut === 'confirme', 422, 'Le reçu n’existe que pour un paiement confirmé.');

        $enLigne = str_starts_with((string) config('app.url'), 'https://');
        $c = $cotisation;
        $date = $c->date_paiement?->format('d/m/Y H:i');
        $texte = "Reçu {$c->reference} : {$c->membre->nom} a payé " . Messages::fcfa($c->montant)
            . " ({$c->libelleMode()}) le {$date} pour la tontine « {$c->pot->nom} »."
            . ($enLigne
                ? ' Reçu PDF : ' . $this->paiements->lienRecu($c) . ' — Vérification : ' . route('verifier', ['reference' => $c->reference])
                : ' Le reçu PDF est joint à ce message.');

        AuditService::log('partage_recu_manuel', "Ouverture du partage du reçu {$c->reference} via le WhatsApp de la trésorière pour « {$c->membre->nom} »", 'cotisations', $c->id);

        return response()->json([
            'texte' => $texte,
            'telephone' => $c->membre->telephone,
            'pdf' => "/cotisations/{$c->id}/recu",
            'fichier' => "recu-{$c->reference}.pdf",
        ]);
    }

    public function renvoyerRecu(Cotisation $cotisation)
    {
        $this->autoriserCotisation($cotisation)->load('membre.pot', 'pot');
        abort_unless($cotisation->statut === 'confirme', 422, 'Le reçu n’existe que pour un paiement confirmé.');

        PdfService::contenuRecu($cotisation);
        $tentatives = $this->paiements->envoyerRecu($cotisation);

        return response()->json(['message' => $this->resumeEnvoi($tentatives), 'envois' => $tentatives]);
    }

    private function resumeEnvoi(array $tentatives): string
    {
        $ok = collect($tentatives)->firstWhere('statut', 'envoye');
        if ($ok) {
            return 'Envoyé par ' . ($ok->canal === 'whatsapp' ? 'WhatsApp' : strtoupper($ok->canal)) . '.';
        }

        return 'Échec de l’envoi : ' . (collect($tentatives)->last()?->erreur ?? 'aucun canal disponible');
    }
}
