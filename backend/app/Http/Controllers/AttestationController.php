<?php

namespace App\Http\Controllers;

use App\Models\Membre;
use App\Services\AuditService;
use App\Services\PdfService;
use Illuminate\Http\Request;

/**
 * F8 — Attestation de participation (contentieux, preuve administrative).
 */
class AttestationController extends Controller
{
    public function participation(Request $request, Membre $membre)
    {
        $this->autoriserMembre($membre);
        $data = $request->validate(['periode' => ['nullable', 'string', 'max:100']]);

        AuditService::log('attestation', "Attestation de participation éditée pour « {$membre->nom} »", 'membres', $membre->id);

        return $this->pdf(PdfService::attestationParticipation($membre, $data['periode'] ?? null),
            'attestation-' . str($membre->nom)->slug() . '.pdf');
    }
}
