<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><title>Registre d'audit</title>@include('pdfs._style')</head>
<body>
<div class="entete">
    <div class="ref">Exporté le<br><strong>{{ $date->format('d/m/Y H:i:s') }}</strong></div>
    <h1>Registre d'audit horodaté et inaltérable</h1>
    <div class="sous">Trésorier·e : {{ $tresoriere->nomAffiche() }} — {{ $tresoriere->telephone }}</div>
</div>

<div class="{{ $verification['integrite'] ? 'sceau' : 'alerte' }}">
    <strong>Vérification d'intégrité :</strong> {{ $verification['message'] }}<br>
    Chaque écriture contient l'empreinte de la précédente (chaînage SHA-256). Empreinte finale :
    <span class="mono">{{ $verification['empreinte_finale'] }}</span>
</div>

<table class="liste" style="margin-top:10px">
    <thead><tr><th>N°</th><th>Horodatage</th><th>Auteur</th><th>Action</th><th>Description</th><th>Signature</th></tr></thead>
    <tbody>
    @foreach($logs as $log)
        <tr>
            <td>{{ $log->id }}</td>
            <td style="white-space:nowrap">{{ $log->horodatage->format('d/m/Y H:i:s') }}</td>
            <td>{{ $log->auteur }}</td>
            <td>{{ str_replace('_', ' ', $log->action) }}</td>
            <td>{{ $log->description }}</td>
            <td class="mono">{{ substr($log->signature_sha256, 0, 16) }}…</td>
        </tr>
    @endforeach
    </tbody>
</table>
<div class="pied">{{ count($logs) }} écriture(s). Les écritures ne peuvent être ni modifiées ni supprimées depuis l'application.</div>
</body></html>
