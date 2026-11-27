<?php

namespace App\Services\Messagerie;

interface SmsDriver
{
    public function envoyer(string $telephone, string $message, ?string $urlStatut = null): ResultatEnvoi;

    public function nom(): string;
}
