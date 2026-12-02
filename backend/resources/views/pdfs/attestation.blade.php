<!DOCTYPE html>
<html lang="fr"><head><meta charset="utf-8"><title>Attestation de participation</title>@include('pdfs._style')</head>
<body>
<div class="entete">
    <div class="ref">N° <strong class="mono">{{ $attestation->reference }}</strong><br>Édité le {{ $date->format('d/m/Y H:i') }}</div>
    <h1>Attestation de participation à une tontine</h1>
    <div class="sous">{{ config('tontine.nom_service') }} — registre horodaté de la trésorière</div>
</div>

<p>Je soussigné(e), <strong>{{ $tresoriere->nomAffiche() }}</strong>, trésorier·e de la tontine <strong>« {{ $pot->nom }} »</strong>
(téléphone {{ $tresoriere->telephone }}), atteste que :</p>

<table class="infos">
    <tr><td class="l">Membre</td><td><strong>{{ $membre->nom }}</strong></td></tr>
    <tr><td class="l">Téléphone</td><td>{{ $membre->telephone }}</td></tr>
    @if($membre->adresse)<tr><td class="l">Adresse</td><td>{{ $membre->adresse }}</td></tr>@endif
    <tr><td class="l">Inscrit le</td><td>{{ $membre->created_at->format('d/m/Y') }} (consentement CDP le {{ $membre->consentement_date?->format('d/m/Y') }})</td></tr>
    <tr><td class="l">Règles de la tontine</td><td>{{ number_format($pot->montant, 0, ',', ' ') }} FCFA par {{ $pot->libellePeriode() }}, début le {{ $pot->date_debut->format('d/m/Y') }}</td></tr>
    <tr><td class="l">Période concernée</td><td>
        @if($attestation->du && $attestation->au) Du {{ $attestation->du->format('d/m/Y') }} au {{ $attestation->au->format('d/m/Y') }}
        @elseif($attestation->du) Depuis le {{ $attestation->du->format('d/m/Y') }}
        @elseif($attestation->au) Jusqu'au {{ $attestation->au->format('d/m/Y') }}
        @else Depuis l'inscription @endif
    </td></tr>
    <tr><td class="l">Total payé sur la période</td><td><strong>{{ number_format($attestation->total, 0, ',', ' ') }} FCFA</strong> ({{ $attestation->nombre_versements }} versement(s))</td></tr>
    <tr><td class="l">Total payé depuis l'inscription</td><td>{{ number_format($situation['montant_paye'], 0, ',', ' ') }} FCFA</td></tr>
    <tr><td class="l">Montant dû à ce jour</td><td>{{ number_format($situation['montant_du'], 0, ',', ' ') }} FCFA</td></tr>
    <tr><td class="l">Reste à payer</td><td>{{ number_format($situation['reste_a_payer'], 0, ',', ' ') }} FCFA</td></tr>
    <tr><td class="l">Tour de bénéfice</td><td>
        @if($membre->tour?->verse_le) A reçu le pot n° {{ $membre->tour->numero }} le {{ $membre->tour->verse_le->format('d/m/Y') }} ({{ number_format($membre->tour->montant_verse, 0, ',', ' ') }} FCFA)
        @elseif($membre->tour) Prévu le {{ $membre->tour->date_prevue->format('d/m/Y') }} (tour n° {{ $membre->tour->numero }})
        @else — @endif
    </td></tr>
    @if($pot->regle_sortie)<tr><td class="l">Règle de sortie acceptée</td><td>{{ $pot->regle_sortie }}</td></tr>@endif
</table>

@if($membre->tour?->verse_le && $situation['reste_a_payer'] > 0)
<div class="alerte">Ce membre a déjà reçu le pot et n'a pas réglé {{ number_format($situation['reste_a_payer'], 0, ',', ' ') }} FCFA de cotisations dues à ce jour.</div>
@endif

@if($cotisations->count())
<h3 style="font-size:12px;color:#1E3A5F;margin:14px 0 6px">Détail des versements</h3>
<table class="liste">
    <thead><tr><th>Date</th><th>Référence</th><th>Moyen</th><th style="text-align:right">Montant</th></tr></thead>
    <tbody>
    @foreach($cotisations as $c)
        <tr><td>{{ $c->date_paiement?->format('d/m/Y H:i') }}</td><td class="mono">{{ $c->reference }}</td><td>{{ $c->libelleMode() }}</td><td style="text-align:right">{{ number_format($c->montant, 0, ',', ' ') }}</td></tr>
    @endforeach
    </tbody>
</table>
@endif

<table class="signatures"><tr><td>Signature de la trésorière</td><td>Visa (police, huissier, autorité)</td></tr></table>

<div class="sceau"><strong>Document scellé.</strong><br><span class="mono">SHA-256 : {{ $empreinte }}</span><br>Vérification de cette attestation : <span class="mono">{{ $url_verification }}</span><br>Chaque versement listé est aussi vérifiable à l'adresse {{ url('/verifier') }}/[référence].</div>
</body></html>
