<?php

namespace App\Http\Controllers;

use App\Models\DemandeCdp;
use App\Models\Membre;
use App\Services\AuditService;
use App\Services\FichierChiffre;
use App\Services\PlanningService;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/**
 * Contraintes légales : canaux de notification et droits des membres
 * (accès, rectification, suppression) au titre de la loi n° 2008-12 (CDP).
 */
class ConfidentialiteController extends Controller
{
    public function index(Request $request)
    {
        $tresorier = $request->user();

        return response()->json([
            'configuration' => $tresorier->configurationNotifications(),
            'demandes' => DemandeCdp::where('tresorier_id', $tresorier->id)->latest()->get(),
            'canaux' => [
                'sms' => config('tontine.sms_driver'),
                'whatsapp' => filled(config('services.twilio.whatsapp_from')),
                'appel' => filled(config('services.twilio.voice_from')),
                'paiement' => config('tontine.paiement_fournisseur'),
            ],
        ]);
    }

    public function majConfiguration(Request $request)
    {
        $data = $request->validate([
            'rappels_whatsapp' => ['sometimes', 'boolean'],
            'repli_sms' => ['sometimes', 'boolean'],
            'appel_vocal_critique' => ['sometimes', 'boolean'],
            'heure_rappel' => ['sometimes', 'integer', 'between:6,21'],
            'jours_avant_escalade' => ['sometimes', 'integer', 'between:1,60'],
        ]);

        $config = $request->user()->configurationNotifications();
        $config->update($data);
        AuditService::log('modification_canaux', 'Réglages des notifications : ' . json_encode($data, JSON_UNESCAPED_UNICODE), 'configurations_notifications', $config->id);

        return response()->json($config->fresh());
    }

    public function creerDemande(Request $request)
    {
        $data = $request->validate([
            'membre_id' => ['required', 'integer', 'exists:membres,id'],
            'type' => ['required', Rule::in(['acces', 'rectification', 'suppression'])],
            'details' => ['nullable', 'string', 'max:2000'],
        ]);
        $membre = $this->autoriserMembre(Membre::findOrFail($data['membre_id']));

        $demande = DemandeCdp::create([
            'tresorier_id' => $request->user()->id,
            'membre_id' => $membre->id,
            'membre_nom' => $membre->nom,
            'type' => $data['type'],
            'details' => $data['details'] ?? null,
        ]);
        AuditService::log('demande_cdp', "Demande CDP « {$data['type']} » enregistrée pour « {$membre->nom} »", 'demandes_cdp', $demande->id);

        return response()->json($demande, 201);
    }

    /** Droit d'accès : export complet des données détenues sur le membre. */
    public function exporterDonnees(DemandeCdp $demande)
    {
        $membre = $this->demandeAutorisee($demande);
        abort_unless($membre, 410, 'Les données de ce membre ont été supprimées.');
        $membre->load('pot:id,nom,tresorier_id', 'pot.tresorier', 'documents', 'cotisations', 'tour');

        $export = [
            'genere_le' => now()->toIso8601String(),
            'responsable_traitement' => $membre->pot->tresorier->nomAffiche() . ' (' . $membre->pot->tresorier->telephone . ')',
            'finalite' => 'Gestion de la tontine, preuve des cotisations et des tours (loi 2008-12 sur les données personnelles).',
            'membre' => $membre->only(['id', 'nom', 'telephone', 'adresse', 'a_whatsapp', 'ordre_tour', 'consentement_date', 'created_at']),
            'tontine' => $membre->pot->nom,
            'pieces_identite' => $membre->documents->map->only(['type', 'nom_original', 'empreinte_sha256', 'created_at']),
            'cotisations' => $membre->cotisations->map->only(['reference', 'montant', 'mode_paiement', 'statut', 'date_paiement']),
            'tour' => $membre->tour?->only(['numero', 'date_prevue', 'montant_verse', 'verse_le']),
            'notifications' => $membre->hasMany(\App\Models\NotificationEnvoyee::class)->get(['canal', 'type', 'statut', 'created_at']),
        ];

        $this->cloturer($demande, 'Export des données remis au membre.');

        return response()->json($export, 200, [
            'Content-Disposition' => 'attachment; filename="donnees-' . str($membre->nom)->slug() . '.json"',
        ], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }

    /**
     * Traite une demande. Pour une suppression : pièces d'identité et photo
     * détruites, identité anonymisée. Les montants payés sont conservés de
     * façon anonyme car ils fondent les droits des autres membres.
     */
    public function traiter(Request $request, DemandeCdp $demande)
    {
        $membre = $this->demandeAutorisee($demande);
        abort_unless($demande->statut === 'en_attente', 422, 'Demande déjà traitée.');

        $data = $request->validate([
            'decision' => ['required', Rule::in(['traitee', 'rejetee'])],
            'reponse' => ['nullable', 'string', 'max:2000'],
        ]);

        if ($data['decision'] === 'traitee' && $demande->type === 'suppression' && $membre) {
            if ($membre->tour?->verse_le && $membre->situation()['reste_a_payer'] > 0) {
                return response()->json([
                    'message' => "Ce membre a reçu son tour et doit encore " . number_format($membre->situation()['reste_a_payer'], 0, ',', ' ')
                        . " FCFA : ses données sont conservées comme preuve jusqu'au règlement (motif légitime). Rejetez la demande en l'expliquant au membre.",
                ], 422);
            }

            DB::transaction(function () use ($membre) {
                foreach ($membre->documents as $doc) {
                    FichierChiffre::supprimer($doc->chemin_fichier);
                    $doc->delete();
                }
                FichierChiffre::supprimer($membre->photo);
                $membre->forceFill([
                    'nom' => 'Membre supprimé n° ' . $membre->id,
                    'telephone' => '+221000000000',
                    'adresse' => null,
                    'photo' => null,
                    'consentement_ip' => null,
                    'archive' => true,
                ])->save();
                $membre->tour()->whereNull('verse_le')->delete();
                $membre->hasMany(\App\Models\NotificationEnvoyee::class)->update(['telephone' => '+221000000000', 'contenu' => '[supprimé]']);
            });
            PlanningService::synchroniser($membre->pot);
        }

        $this->cloturer($demande, $data['reponse'] ?? null, $data['decision']);

        return response()->json($demande->fresh());
    }

    private function demandeAutorisee(DemandeCdp $demande): ?Membre
    {
        abort_unless((int) $demande->tresorier_id === (int) auth()->id(), 403);

        return $demande->membre;
    }

    private function cloturer(DemandeCdp $demande, ?string $reponse, string $statut = 'traitee'): void
    {
        $demande->update(['statut' => $statut, 'reponse' => $reponse, 'traitee_le' => now()]);
        AuditService::log('traitement_cdp', "Demande CDP « {$demande->type} » de « {$demande->membre_nom} » : {$statut}"
            . ($reponse ? " — {$reponse}" : ''), 'demandes_cdp', $demande->id);
    }
}
