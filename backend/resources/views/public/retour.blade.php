@extends('public._layout', ['titre' => 'Paiement'])
@section('contenu')
    @if($annule)
        <h1 class="ko">Paiement annulé</h1>
        <p>Aucun montant n'a été débité. Vous pouvez réessayer avec le même lien ou contacter votre trésorière.</p>
    @elseif($c->statut === 'confirme')
        <h1 class="ok">Paiement reçu. Merci !</h1>
        <p>Votre reçu vous est envoyé par WhatsApp ou SMS.</p>
    @else
        <h1>Paiement en cours de confirmation</h1>
        <p>Si vous avez validé le paiement sur votre téléphone, la confirmation arrive dans quelques minutes. Votre reçu vous sera envoyé par WhatsApp ou SMS.</p>
    @endif
    <table>
        <tr><td>Tontine</td><td>{{ $c->pot->nom }}</td></tr>
        <tr><td>Montant</td><td><strong>{{ number_format($c->montant, 0, ',', ' ') }} FCFA</strong></td></tr>
        <tr><td>Référence</td><td class="mono">{{ $c->reference }}</td></tr>
    </table>
    <p class="gris">Vous pouvez fermer cette page.</p>
@endsection
