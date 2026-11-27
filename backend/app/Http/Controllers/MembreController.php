<?php

namespace App\Http\Controllers;

use App\Models\Document;
use App\Models\Membre;
use App\Models\Pot;
use App\Services\AuditService;
use App\Services\FichierChiffre;
use App\Services\PlanningService;
use App\Support\Telephone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * F2 / F3 — Membres et dossier de garanties (CNI chiffrées).
 */
class MembreController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['pot_id' => ['nullable', 'integer']]);

        $query = Membre::with(['pot:id,nom,montant,periode,tresorier_id,date_debut,delai_grace_jours,beneficiaires_par_tour', 'documents', 'tour'])
            ->where('archive', false)
            ->whereHas('pot', fn ($q) => $q->where('tresorier_id', $request->user()->id));

        if ($request->filled('pot_id')) {
            $query->where('pot_id', $request->integer('pot_id'));
        }

        $membres = $query->orderBy('pot_id')->orderBy('ordre_tour')->get();

        return response()->json($membres->map(fn (Membre $m) => $this->presenter($m)));
    }

    public function store(Request $request)
    {
        $this->normaliserTelephone($request);

        $data = $request->validate([
            'pot_id' => ['required', 'integer', 'exists:pots,id'],
            'nom' => ['required', 'string', 'min:2', 'max:120'],
            'telephone' => ['required', 'string', 'regex:' . Telephone::REGEX_MOBILE_SN,
                Rule::unique('membres')->where(fn ($q) => $q->where('pot_id', $request->input('pot_id'))->where('archive', false))],
            'adresse' => ['nullable', 'string', 'max:255'],
            'a_whatsapp' => ['sometimes', 'boolean'],
            'photo' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'cni_recto' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            'cni_verso' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
            'consentement' => ['accepted'],
        ], [
            'telephone.regex' => 'Numéro mobile sénégalais invalide (ex. 77 123 45 67).',
            'telephone.unique' => 'Ce numéro est déjà inscrit dans cette tontine.',
            'consentement.accepted' => "Le consentement du membre au stockage de ses données (CDP) est obligatoire.",
        ]);

        $pot = $this->autoriserPot(Pot::findOrFail($data['pot_id']));

        if ($pot->archive) {
            throw ValidationException::withMessages(['pot_id' => 'Cette tontine est archivée.']);
        }

        $membre = DB::transaction(function () use ($request, $data, $pot) {
            $membre = Membre::create([
                'pot_id' => $pot->id,
                'nom' => $data['nom'],
                'telephone' => $data['telephone'],
                'adresse' => $data['adresse'] ?? null,
                'a_whatsapp' => $request->boolean('a_whatsapp', true),
                'ordre_tour' => (int) $pot->membresActifs()->max('ordre_tour') + 1,
                'consentement_date' => now(),
                'consentement_ip' => $request->ip(),
            ]);

            if ($request->hasFile('photo')) {
                $f = FichierChiffre::enregistrer($request->file('photo'), "photos/{$membre->id}");
                $membre->forceFill(['photo' => $f['chemin']])->save();
            }

            foreach (['cni_recto', 'cni_verso'] as $type) {
                if ($request->hasFile($type)) {
                    $this->ajouterFichier($membre, $type, $request->file($type));
                }
            }

            return $membre;
        });

        PlanningService::synchroniser($pot);

        AuditService::log('creation_membre', "Ajout de « {$membre->nom} » ({$membre->telephone}) à « {$pot->nom} », tour n° {$membre->ordre_tour}. Consentement CDP recueilli.", 'membres', $membre->id);

        return response()->json($this->presenter($membre->fresh(['pot', 'documents', 'tour'])), 201);
    }

    public function show(Membre $membre)
    {
        $this->autoriserMembre($membre)->load(['pot', 'documents', 'tour']);

        return response()->json(array_merge($this->presenter($membre), [
            'cotisations' => $membre->cotisations()->latest()->get(),
        ]));
    }

    public function update(Request $request, Membre $membre)
    {
        $this->autoriserMembre($membre);
        $this->normaliserTelephone($request);

        $data = $request->validate([
            'nom' => ['sometimes', 'string', 'min:2', 'max:120'],
            'telephone' => ['sometimes', 'string', 'regex:' . Telephone::REGEX_MOBILE_SN,
                Rule::unique('membres')->ignore($membre->id)->where(fn ($q) => $q->where('pot_id', $membre->pot_id)->where('archive', false))],
            'adresse' => ['nullable', 'string', 'max:255'],
            'a_whatsapp' => ['sometimes', 'boolean'],
            'ordre_tour' => ['sometimes', 'integer', 'min:1'],
        ], ['telephone.regex' => 'Numéro mobile sénégalais invalide (ex. 77 123 45 67).']);

        $ordre = $data['ordre_tour'] ?? null;
        unset($data['ordre_tour']);

        $membre->fill($data);
        $changements = collect($membre->getDirty())->except('updated_at')->keys()->implode(', ');
        $membre->save();

        if ($ordre !== null && $ordre !== $membre->ordre_tour) {
            if ($membre->tour?->verse_le) {
                throw ValidationException::withMessages(['ordre_tour' => 'Ce membre a déjà reçu son tour : son rang ne peut plus changer.']);
            }
            PlanningService::deplacer($membre, $ordre);
            $changements .= ($changements ? ', ' : '') . "rang de tour → {$ordre}";
        }

        if ($changements !== '') {
            AuditService::log('modification_membre', "Modification de « {$membre->nom} » : {$changements}", 'membres', $membre->id);
        }

        return response()->json($this->presenter($membre->fresh(['pot', 'documents', 'tour'])));
    }

    /** Retrait d'un membre : archivé (l'historique des paiements reste une preuve). */
    public function destroy(Membre $membre)
    {
        $this->autoriserMembre($membre);

        if ($membre->tour?->verse_le) {
            return response()->json(['message' => 'Ce membre a déjà reçu son tour : il ne peut pas être retiré avant la fin du cycle.'], 422);
        }

        $membre->forceFill(['archive' => true])->save();
        $membre->tour()?->whereNull('verse_le')->delete();
        PlanningService::synchroniser($membre->pot);

        AuditService::log('retrait_membre', "Retrait de « {$membre->nom} » de la tontine « {$membre->pot->nom} » (historique conservé)", 'membres', $membre->id);

        return response()->json(['message' => 'Membre retiré de la tontine.']);
    }

    public function photo(Membre $membre)
    {
        $this->autoriserMembre($membre);
        abort_unless($membre->photo, 404);

        $contenu = FichierChiffre::lire($membre->photo);
        abort_if($contenu === null, 404);

        return response($contenu, 200, [
            'Content-Type' => (new \finfo(FILEINFO_MIME_TYPE))->buffer($contenu) ?: 'image/jpeg',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function majPhoto(Request $request, Membre $membre)
    {
        $this->autoriserMembre($membre);
        $request->validate(['photo' => ['required', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120']]);

        FichierChiffre::supprimer($membre->photo);
        $f = FichierChiffre::enregistrer($request->file('photo'), "photos/{$membre->id}");
        $membre->forceFill(['photo' => $f['chemin']])->save();
        AuditService::log('modification_photo', "Nouvelle photo pour « {$membre->nom} »", 'membres', $membre->id);

        return response()->json($this->presenter($membre->fresh(['pot', 'documents', 'tour'])));
    }

    public function ajouterDocument(Request $request, Membre $membre)
    {
        $this->autoriserMembre($membre);
        $data = $request->validate([
            'type' => ['required', Rule::in(['cni_recto', 'cni_verso', 'autre_garantie'])],
            'fichier' => ['required', 'file', 'mimes:jpg,jpeg,png,webp,pdf', 'max:8192'],
        ]);

        $document = $this->ajouterFichier($membre, $data['type'], $request->file('fichier'));

        return response()->json($document, 201);
    }

    public function voirDocument(Document $document)
    {
        $membre = $this->autoriserMembre($document->membre);
        $contenu = FichierChiffre::lire($document->chemin_fichier);
        abort_if($contenu === null, 404, 'Fichier introuvable.');

        AuditService::log('consultation_document', "Consultation de la pièce « {$document->type} » de « {$membre->nom} »", 'documents', $document->id);

        return response($contenu, 200, [
            'Content-Type' => $document->mime ?: 'application/octet-stream',
            'Content-Disposition' => 'inline; filename="' . ($document->nom_original ?: 'document') . '"',
            'Cache-Control' => 'no-store, private',
        ]);
    }

    public function supprimerDocument(Document $document)
    {
        $membre = $this->autoriserMembre($document->membre);
        FichierChiffre::supprimer($document->chemin_fichier);
        $id = $document->id;
        $type = $document->type;
        $document->delete();

        AuditService::log('suppression_document', "Suppression de la pièce « {$type} » de « {$membre->nom} »", 'documents', $id);

        return response()->json(['message' => 'Document supprimé.']);
    }

    private function ajouterFichier(Membre $membre, string $type, $fichier): Document
    {
        // Un seul recto et un seul verso : on remplace l'ancien
        if ($type !== 'autre_garantie') {
            foreach ($membre->documents()->where('type', $type)->get() as $ancien) {
                FichierChiffre::supprimer($ancien->chemin_fichier);
                $ancien->delete();
            }
        }

        $f = FichierChiffre::enregistrer($fichier, "documents/{$membre->id}");
        $document = $membre->documents()->create([
            'type' => $type,
            'nom_original' => $f['nom'],
            'mime' => $f['mime'],
            'chemin_fichier' => $f['chemin'],
            'empreinte_sha256' => $f['empreinte'],
            'chiffre' => true,
        ]);

        AuditService::log('ajout_document', "Ajout de la pièce « {$type} » (chiffrée, SHA-256 {$f['empreinte']}) pour « {$membre->nom} »", 'documents', $document->id);

        return $document;
    }

    private function normaliserTelephone(Request $request): void
    {
        if ($request->filled('telephone')) {
            $request->merge(['telephone' => Telephone::normaliser($request->input('telephone'))]);
        }
        if ($request->has('a_whatsapp')) {
            $request->merge(['a_whatsapp' => filter_var($request->input('a_whatsapp'), FILTER_VALIDATE_BOOLEAN)]);
        }
    }

    private function presenter(Membre $m): array
    {
        $types = $m->documents->pluck('type');

        return array_merge($m->toArray(), $m->situation(), [
            'a_photo' => (bool) $m->photo,
            'dossier' => $types->contains('cni_recto') && $types->contains('cni_verso') ? 'complet' : 'incomplet',
        ]);
    }
}
