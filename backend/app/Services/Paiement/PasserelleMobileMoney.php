<?php

namespace App\Services\Paiement;

use App\Models\Cotisation;
use Illuminate\Http\Request;

interface PasserelleMobileMoney
{
    public function nom(): string;

    /**
     * Crée la demande de paiement chez l'agrégateur.
     *
     * @return array{lien: string, token: string, brut: array}
     */
    public function creerPaiement(Cotisation $cotisation): array;

    /** Interroge l'agrégateur : confirme | en_attente | echoue | annule */
    public function verifierStatut(Cotisation $cotisation): string;

    /**
     * Valide et interprète une notification IPN.
     *
     * @return array{reference: ?string, token: ?string, statut: string, telephone: ?string, brut: array}|null
     *         null si la notification n'est pas authentique
     */
    public function lireIpn(Request $request): ?array;
}
