<?php

namespace App\Services;

use App\Models\Cotisation;
use App\Models\Membre;
use App\Services\Paiement\PasserelleMobileMoney;
use App\Services\Paiement\PayDunya;
use App\Services\Paiement\PayTech;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\URL;
use Throwable;

class PaiementService
{
    public function __construct(private readonly NotificationService $notifications)
    {
    }

    public function passerelle(?string $nom = null): PasserelleMobileMoney
    {
        return match ($nom ?? config('tontine.paiement_fournisseur')) {
            'paytech' => app(PayTech::class),
            default => app(PayDunya::class),
        };
    }

    /**
     * F4 — Génère un lien de paiement réel chez l'agrégateur pour l'opérateur
     * choisi. Le lien peut être envoyé directement au membre.
     */
    public function creerLien(Membre $membre, int $montant, string $mode, bool $envoyerAuMembre = false): Cotisation
    {
        $passerelle = $this->passerelle();

        $cotisation = Cotisation::create([
            'membre_id' => $membre->id,
            'pot_id' => $membre->pot_id,
            'montant' => $montant,
            'mode_paiement' => $mode,
            'statut' => 'en_attente',
            'reference' => Cotisation::nouvelleReference(),
            'fournisseur' => $passerelle->nom(),
            'saisi_par' => 'systeme',
        ]);
        $cotisation->setRelation('membre', $membre);
        $cotisation->setRelation('pot', $membre->pot);

        try {
            $resultat = $passerelle->creerPaiement($cotisation);
        } catch (Throwable $e) {
            $cotisation->forceFill(['statut' => 'echoue', 'note' => mb_substr($e->getMessage(), 0, 500)])->save();
            throw $e;
        }

        $cotisation->forceFill([
            'lien_paiement' => $resultat['lien'],
            'token_fournisseur' => $resultat['token'],
            'reponse_fournisseur' => $resultat['brut'],
        ])->save();

        AuditService::log('generation_lien_paiement',
            "Lien de paiement {$cotisation->libelleMode()} de " . Messages::fcfa($montant)
            . " pour « {$membre->nom} » (réf. {$cotisation->reference}, {$passerelle->nom()})",
            'cotisations', $cotisation->id);

        if ($envoyerAuMembre) {
            $this->envoyerLien($cotisation);
        }

        return $cotisation;
    }

    public function envoyerLien(Cotisation $c): array
    {
        [$texte, $vars] = Messages::lienPaiement($c->membre, $c, (string) $c->lien_paiement);

        return $this->notifications->notifierMembre($c->membre, 'lien_paiement', $texte, $vars);
    }

    /** Saisie manuelle d'un paiement en espèces (option conservée par F4). */
    public function enregistrerEspeces(Membre $membre, int $montant, ?CarbonInterface $date = null, ?string $note = null): Cotisation
    {
        $cotisation = Cotisation::create([
            'membre_id' => $membre->id,
            'pot_id' => $membre->pot_id,
            'montant' => $montant,
            'mode_paiement' => 'especes',
            'statut' => 'en_attente',
            'reference' => Cotisation::nouvelleReference('ESP'),
            'saisi_par' => 'tresorier',
            'note' => $note,
        ]);

        return $this->confirmer($cotisation, null, null, $date);
    }

    /**
     * Confirme un paiement (idempotent) : met à jour le registre, produit le
     * reçu PDF horodaté et l'envoie au membre par WhatsApp (ou SMS).
     */
    public function confirmer(Cotisation $cotisation, ?string $telephonePayeur = null, ?array $brut = null, ?CarbonInterface $date = null): Cotisation
    {
        $aConfirmer = DB::transaction(function () use ($cotisation, $telephonePayeur, $brut, $date) {
            $c = Cotisation::whereKey($cotisation->id)->lockForUpdate()->first();
            if ($c->statut === 'confirme') {
                return false;
            }

            $c->forceFill([
                'statut' => 'confirme',
                'date_paiement' => $date ?? now(),
                'telephone_payeur' => $telephonePayeur ?: $c->telephone_payeur,
                'reponse_fournisseur' => $brut ?? $c->reponse_fournisseur,
            ])->save();

            return true;
        });

        $cotisation->refresh()->load('membre.pot', 'pot');

        if (! $aConfirmer) {
            return $cotisation;
        }

        $membre = $cotisation->membre;
        $tresorierId = $cotisation->pot->tresorier_id;

        AuditService::log('confirmation_paiement',
            "Paiement confirmé : " . Messages::fcfa($cotisation->montant) . " de « {$membre->nom} » ({$cotisation->libelleMode()}, réf. {$cotisation->reference})"
            . ($cotisation->fournisseur ? " — confirmé par {$cotisation->fournisseur}" : ' — saisi par la trésorière'),
            'cotisations', $cotisation->id, $tresorierId,
            $cotisation->saisi_par === 'tresorier' ? null : 'Système (' . $cotisation->fournisseur . ')');

        try {
            PdfService::genererRecu($cotisation);
            $this->envoyerRecu($cotisation);
        } catch (Throwable $e) {
            Log::error('Reçu non envoyé', ['cotisation' => $cotisation->id, 'erreur' => $e->getMessage()]);
        }

        return $cotisation;
    }

    public function envoyerRecu(Cotisation $c): array
    {
        $lien = $this->lienRecu($c);
        [$texte, $vars] = Messages::recu($c->membre, $c, $lien);

        $tentatives = $this->notifications->notifierMembre($c->membre, 'recu', $texte, $vars, $lien);

        AuditService::log('envoi_recu', "Reçu {$c->reference} envoyé à « {$c->membre->nom} » ("
            . collect($tentatives)->map(fn ($n) => $n->canal . ' : ' . $n->statut)->implode(', ') . ')',
            'cotisations', $c->id, $c->pot->tresorier_id, auth()->check() ? null : 'Système (automatique)');

        return $tentatives;
    }

    public function lienRecu(Cotisation $c): string
    {
        return URL::temporarySignedRoute('recus.telecharger', now()->addDays(config('tontine.lien_recu_jours')),
            ['reference' => $c->reference]);
    }

    /** Applique un statut renvoyé par l'agrégateur (IPN ou vérification). */
    public function appliquerStatut(Cotisation $c, string $statut, ?string $telephone = null, ?array $brut = null): Cotisation
    {
        if ($c->statut === 'confirme') {
            return $c;
        }

        if ($statut === 'confirme') {
            return $this->confirmer($c, $telephone, $brut);
        }

        if (in_array($statut, ['annule', 'echoue'], true) && $c->statut === 'en_attente') {
            $c->forceFill(['statut' => $statut, 'reponse_fournisseur' => $brut ?? $c->reponse_fournisseur])->save();
            AuditService::log('paiement_' . $statut, "Paiement {$c->reference} " . ($statut === 'annule' ? 'annulé' : 'échoué')
                . " chez {$c->fournisseur}", 'cotisations', $c->id, $c->pot->tresorier_id, 'Système (' . $c->fournisseur . ')');
        }

        return $c;
    }

    /** Interroge l'agrégateur pour une cotisation en attente. */
    public function synchroniser(Cotisation $c): Cotisation
    {
        if ($c->statut !== 'en_attente' || ! $c->fournisseur || ! $c->token_fournisseur) {
            return $c;
        }

        $statut = $this->passerelle($c->fournisseur)->verifierStatut($c);

        return $this->appliquerStatut($c, $statut);
    }
}
