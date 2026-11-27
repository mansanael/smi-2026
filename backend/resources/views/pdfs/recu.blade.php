<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><title>Reçu {{ $c->reference }}</title>@include('pdfs._style')</head>
<body>
<div class="entete">
    <div class="ref">Reçu n°<br><strong>{{ $c->reference }}</strong></div>
    <h1>Reçu de cotisation</h1>
    <div class="sous">Tontine « {{ $pot->nom }} »</div>
</div>

<p class="montant">{{ number_format($c->montant, 0, ',', ' ') }} FCFA</p>

<table class="infos">
    <tr><td class="l">Membre</td><td><strong>{{ $membre->nom }}</strong> — {{ $membre->telephone }}</td></tr>
    <tr><td class="l">Tontine</td><td>{{ $pot->nom }} ({{ number_format($pot->montant, 0, ',', ' ') }} FCFA par {{ $pot->libellePeriode() }})</td></tr>
    <tr><td class="l">Moyen de paiement</td><td>{{ $c->libelleMode() }}@if($c->fournisseur) — via {{ ucfirst($c->fournisseur) }}@endif</td></tr>
    @if($c->token_fournisseur)<tr><td class="l">Transaction opérateur</td><td class="mono">{{ $c->token_fournisseur }}</td></tr>@endif
    @if($c->telephone_payeur)<tr><td class="l">Numéro payeur</td><td>{{ $c->telephone_payeur }}</td></tr>@endif
    <tr><td class="l">Date et heure du paiement</td><td>{{ $c->date_paiement?->format('d/m/Y à H:i:s') }} (heure de Dakar)</td></tr>
    <tr><td class="l">Encaissé par</td><td>{{ $tresoriere->nomAffiche() }} ({{ $tresoriere->telephone }})</td></tr>
    <tr><td class="l">Total payé à ce jour</td><td>{{ number_format($situation['montant_paye'], 0, ',', ' ') }} FCFA</td></tr>
    <tr><td class="l">Reste dû à ce jour</td><td>{{ number_format($situation['reste_a_payer'], 0, ',', ' ') }} FCFA</td></tr>
    @if($c->note)<tr><td class="l">Note</td><td>{{ $c->note }}</td></tr>@endif
</table>

<div class="sceau">
    <strong>Document scellé.</strong> Ce reçu est enregistré dans le registre inaltérable de la trésorière.
    Toute modification des informations ci-dessus change l'empreinte suivante :<br>
    <span class="mono">SHA-256 : {{ $empreinte }}</span><br>
    Vérifier l'authenticité : <span class="mono">{{ $url_verification }}</span>
</div>

<div class="pied">Émis le {{ now()->format('d/m/Y à H:i') }}. Conservez ce reçu : il constitue une preuve de paiement en cas de contestation.</div>
</body></html>
