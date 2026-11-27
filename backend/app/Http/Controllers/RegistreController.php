<?php

namespace App\Http\Controllers;

use App\Models\AuditLog;
use App\Services\AuditService;
use App\Services\PdfService;
use Illuminate\Http\Request;

/**
 * F5 — Registre inaltérable et horodaté (propre à chaque trésorière).
 */
class RegistreController extends Controller
{
    public function index(Request $request)
    {
        $request->validate(['action' => ['nullable', 'string', 'max:50'], 'search' => ['nullable', 'string', 'max:100']]);

        $logs = AuditLog::where('tresorier_id', $request->user()->id)
            ->when($request->filled('action'), fn ($q) => $q->where('action', $request->input('action')))
            ->when($request->filled('search'), function ($q) use ($request) {
                $s = '%' . str_replace(['%', '_'], ['\%', '\_'], $request->input('search')) . '%';
                $q->where(fn ($w) => $w->where('description', 'like', $s)->orWhere('auteur', 'like', $s));
            })
            ->orderByDesc('id')->limit(1000)->get();

        return response()->json($logs);
    }

    public function integrite(Request $request)
    {
        return response()->json(AuditService::verifier($request->user()->id));
    }

    public function exporter(Request $request)
    {
        $verification = AuditService::verifier($request->user()->id);
        AuditService::log('export_registre', 'Export PDF du registre (' . $verification['nombre_logs'] . ' écritures, intégrité : '
            . ($verification['integrite'] ? 'OK' : 'ALTÉRÉ') . ')');

        return $this->pdf(PdfService::registre($request->user(), AuditService::verifier($request->user()->id)),
            'registre-audit-' . now()->format('Ymd-His') . '.pdf');
    }
}
