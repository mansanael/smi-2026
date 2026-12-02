<?php

namespace App\Http\Controllers;

use App\Models\Membre;
use App\Services\AuditService;
use App\Services\PdfService;
use Illuminate\Http\Request;

/**
 * F8 — Attestation de participation (contentieux, preuve administrative).
 * Elle porte une référence unique, peut couvrir une période (du … au …)
 * et se vérifie en ligne comme un reçu.
 */
class AttestationController extends Controller
{
    public function participation(Request $request, Membre $membre)
    {
        $this->autoriserMembre($membre);
        $data = $request->validate([
            'du' => ['nullable', 'date'],
            'au' => ['nullable', 'date', 'after_or_equal:du'],
        ], ['au.after_or_equal' => 'La date de fin doit être postérieure à la date de début.']);

        [$pdf, $attestation] = PdfService::attestationParticipation($membre, $data['du'] ?? null, $data['au'] ?? null);

        AuditService::log('attestation', "Attestation {$attestation->reference} éditée pour « {$membre->nom} » ("
            . number_format($attestation->total, 0, ',', ' ') . ' FCFA, ' . $attestation->nombre_versements . ' versement(s))',
            'membres', $membre->id);

        return $this->pdf($pdf, 'attestation-' . str($membre->nom)->slug() . '.pdf');
    }
}
