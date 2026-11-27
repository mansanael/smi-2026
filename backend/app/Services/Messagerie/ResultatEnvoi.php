<?php

namespace App\Services\Messagerie;

final class ResultatEnvoi
{
    public function __construct(
        public readonly bool $succes,
        public readonly string $fournisseur,
        public readonly ?string $identifiant = null,
        public readonly ?string $erreur = null,
        public readonly ?string $statutLivraison = null,
    ) {
    }

    public static function ok(string $fournisseur, ?string $identifiant, ?string $statut = null): self
    {
        return new self(true, $fournisseur, $identifiant, null, $statut);
    }

    public static function echec(string $fournisseur, string $erreur): self
    {
        return new self(false, $fournisseur, null, $erreur, 'failed');
    }
}
