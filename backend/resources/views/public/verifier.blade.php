@extends('public._layout', ['titre' => 'Vérification de document'])
@section('contenu')
    @if(! $document)
        <h1 class="ko">Document introuvable</h1>
        <p>Aucun document confirmé ne porte la référence <span class="mono">{{ $reference }}</span>. Ce document n'est pas authentique ou la référence est mal saisie.</p>
    @else
        @php $integre = $document['empreinte_enregistree'] && hash_equals($document['empreinte_enregistree'], $document['empreinte']); @endphp
        <h1 class="{{ $integre ? 'ok' : 'ko' }}">{{ $integre ? 'Document authentique' : 'Attention : document modifié' }}</h1>
        <p class="gris">{{ $document['type'] }} {{ str_starts_with($document['type'], 'Attestation') ? 'enregistrée' : 'enregistré' }} dans le registre de la trésorière.</p>
        <div class="grand">{{ number_format($document['montant'], 0, ',', ' ') }} FCFA</div>
        <table>
            <tr><td>Référence</td><td class="mono">{{ $document['reference'] }}</td></tr>
            <tr><td>Tontine</td><td>{{ $document['tontine'] }}</td></tr>
            <tr><td>Membre</td><td>{{ $document['beneficiaire'] }}</td></tr>
            @isset($document['periode'])<tr><td>Période</td><td>{{ $document['periode'] }}</td></tr>@endisset
            @isset($document['mode'])<tr><td>Moyen</td><td>{{ $document['mode'] }}</td></tr>@endisset
            <tr><td>Date</td><td>{{ $document['date']?->format('d/m/Y H:i') }}</td></tr>
            <tr><td>Trésorière</td><td>{{ $document['tresoriere'] }}</td></tr>
        </table>
        <p class="gris">Empreinte SHA-256 attendue sur le document :</p>
        <p class="mono">{{ $document['empreinte'] }}</p>
    @endif
@endsection
