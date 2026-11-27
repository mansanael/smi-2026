<?php

namespace App\Http\Controllers;

use App\Models\Pot;
use App\Services\AuditService;
use App\Services\Messages;
use App\Services\PlanningService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * F1 — Gestion des tontines.
 */
class PotController extends Controller
{
    public function index(Request $request)
    {
        $pots = $request->user()->pots()->with(['membresActifs.tour', 'tours'])->orderBy('archive')->latest()->get();

        return response()->json($pots->map(fn (Pot $p) => $this->resume($p)));
    }

    public function store(Request $request)
    {
        $data = $this->valider($request);
        $pot = $request->user()->pots()->create($data);

        AuditService::log('creation_pot', "Création de la tontine « {$pot->nom} » : " . Messages::fcfa($pot->montant)
            . " par {$pot->libellePeriode()}, début le {$pot->date_debut->format('d/m/Y')}", 'pots', $pot->id);

        return response()->json($this->resume($pot->fresh()), 201);
    }

    public function show(Pot $pot)
    {
        $this->autoriserPot($pot)->load(['membresActifs.tour', 'membresActifs.documents', 'tours.membre']);

        return response()->json(array_merge($this->resume($pot), [
            'membres' => $pot->membresActifs->sortBy('ordre_tour')->values()->map(fn ($m) => array_merge($m->toArray(), $m->situation())),
            'tours' => $pot->tours->sortBy([['numero', 'asc'], ['id', 'asc']])->values(),
        ]));
    }

    public function update(Request $request, Pot $pot)
    {
        $this->autoriserPot($pot);
        $data = $this->valider($request, true);

        $avant = $pot->only(array_keys($data));
        $pot->fill($data);

        // Un calendrier déjà entamé ne peut plus changer sans fausser les dettes des membres.
        $aDesPaiements = $pot->cotisations()->where('statut', 'confirme')->exists();
        if ($aDesPaiements && $pot->isDirty(['montant', 'periode', 'date_debut'])) {
            return response()->json([
                'message' => 'Des cotisations ont déjà été encaissées : le montant, la périodicité et la date de début ne peuvent plus changer. Créez une nouvelle tontine pour un nouveau cycle.',
            ], 422);
        }

        if ($pot->isDirty('archive')) {
            $pot->archive_le = $pot->archive ? now() : null;
        }

        $changements = collect($pot->getDirty())->except(['archive_le', 'updated_at'])
            ->map(fn ($v, $k) => "{$k} : " . json_encode($avant[$k] ?? null, JSON_UNESCAPED_UNICODE) . ' → ' . json_encode($v, JSON_UNESCAPED_UNICODE))
            ->implode(' ; ');
        $pot->save();

        if ($changements !== '') {
            AuditService::log(isset($data['archive']) && count($data) === 1 ? ($pot->archive ? 'archivage_pot' : 'reactivation_pot') : 'modification_pot',
                "Tontine « {$pot->nom} » — {$changements}", 'pots', $pot->id);
        }

        PlanningService::synchroniser($pot);

        return response()->json($this->resume($pot->fresh()));
    }

    public function destroy(Pot $pot)
    {
        $this->autoriserPot($pot);

        if ($pot->cotisations()->where('statut', 'confirme')->exists()) {
            return response()->json([
                'message' => 'Cette tontine contient des paiements : elle ne peut pas être supprimée (preuve). Archivez-la plutôt.',
            ], 422);
        }

        $nom = $pot->nom;
        $id = $pot->id;
        $pot->delete();
        AuditService::log('suppression_pot', "Suppression de la tontine vide « {$nom} »", 'pots', $id);

        return response()->json(['message' => 'Tontine supprimée.']);
    }

    private function valider(Request $request, bool $partiel = false): array
    {
        $r = $partiel ? 'sometimes' : 'required';

        return $request->validate([
            'nom' => [$r, 'string', 'min:2', 'max:120'],
            'montant' => [$r, 'integer', 'min:100', 'max:100000000'],
            'periode' => [$r, Rule::in(['quotidienne', 'hebdomadaire', 'mensuelle'])],
            'date_debut' => [$r, 'date'],
            'beneficiaires_par_tour' => ['sometimes', 'integer', 'min:1', 'max:20'],
            'delai_grace_jours' => ['sometimes', 'integer', 'min:0', 'max:30'],
            'regle_sortie' => ['nullable', 'string', 'max:2000'],
            'rappels_auto' => ['sometimes', 'boolean'],
            'archive' => ['sometimes', 'boolean'],
        ], [
            'montant.min' => 'La cotisation minimale est de 100 FCFA.',
        ]);
    }

    private function resume(Pot $pot): array
    {
        $pot->loadMissing(['membresActifs.tour', 'tours']);
        $membres = $pot->membresActifs;
        $situations = $membres->map(fn ($m) => $m->situation());
        $echeance = $pot->echeanceCourante();
        $tourActuel = $pot->tours->where('numero', max(1, $echeance))->whereNull('verse_le')->first();
        $versés = $pot->tours->whereNotNull('verse_le')->count();

        return array_merge($pot->toArray(), [
            'membres_count' => $membres->count(),
            'echeance_courante' => $echeance,
            'nombre_echeances' => $pot->nombreEcheances(),
            'prochaine_echeance' => $echeance < $pot->nombreEcheances() || $pot->nombreEcheances() === 0
                ? $pot->dateEcheance($echeance + 1)->toDateString() : null,
            'total_collecte' => (int) $pot->cotisations()->where('statut', 'confirme')->sum('montant'),
            'total_du' => (int) $situations->sum('montant_du'),
            'retards' => $situations->where('statut_paiement', 'retard')->count(),
            'tours_verses' => $versés,
            'progression' => $membres->count() ? (int) round($versés / $membres->count() * 100) : 0,
            'montant_tour' => PlanningService::montantTour($pot),
            'tour_actuel' => $tourActuel ? ['id' => $tourActuel->id, 'nom' => $membres->firstWhere('id', $tourActuel->membre_id)?->nom, 'date' => $tourActuel->date_prevue->toDateString()] : null,
        ]);
    }
}
