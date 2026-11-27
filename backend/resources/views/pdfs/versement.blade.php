<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><title>Remise du pot</title>@include('pdfs._style')</head>
<body>
<div class="entete">
    <div class="ref">Réf.<br><strong>TOUR-{{ $tour->id }}</strong></div>
    <h1>Attestation de remise du pot</h1>
    <div class="sous">Tontine « {{ $pot->nom }} »</div>
</div>

<p>Le pot du tour n° <strong>{{ $tour->numero }}</strong> a été remis à :</p>
<p class="montant">{{ number_format($tour->montant_verse, 0, ',', ' ') }} FCFA</p>

<table class="infos">
    <tr><td class="l">Bénéficiaire</td><td><strong>{{ $membre->nom }}</strong> — {{ $membre->telephone }}</td></tr>
    @if($membre->adresse)<tr><td class="l">Adresse</td><td>{{ $membre->adresse }}</td></tr>@endif
    <tr><td class="l">Date et heure de remise</td><td>{{ $tour->verse_le->format('d/m/Y à H:i') }}</td></tr>
    <tr><td class="l">Moyen</td><td>{{ \App\Models\Cotisation::LIBELLES_MODES[$tour->mode_versement] ?? $tour->mode_versement }}</td></tr>
    <tr><td class="l">Remis par</td><td>{{ $tresoriere->nomAffiche() }} ({{ $tresoriere->telephone }})</td></tr>
    <tr><td class="l">Cotisations déjà payées</td><td>{{ number_format($membre->totalPaye(), 0, ',', ' ') }} FCFA</td></tr>
    <tr><td class="l">Cotisations restant à payer jusqu'à la fin du cycle</td><td><strong>{{ number_format($restant, 0, ',', ' ') }} FCFA</strong></td></tr>
</table>

<div class="alerte">Engagement : le bénéficiaire reconnaît avoir reçu la somme ci-dessus et s'engage à continuer de payer ses cotisations jusqu'à la fin du cycle, conformément au règlement de la tontine.
@if($pot->regle_sortie) Règle de sortie : {{ $pot->regle_sortie }}@endif</div>

<table class="signatures"><tr><td>Signature du bénéficiaire</td><td>Signature de la trésorière</td></tr></table>

<div class="sceau"><strong>Document scellé.</strong><br><span class="mono">SHA-256 : {{ $empreinte }}</span><br>Vérification : <span class="mono">{{ $url_verification }}</span></div>
</body></html>
