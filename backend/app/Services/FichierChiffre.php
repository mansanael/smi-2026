<?php

namespace App\Services;

use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Storage;

/**
 * Stockage chiffré (AES-256 via APP_KEY) des pièces d'identité et photos,
 * sur le disque privé (jamais accessible publiquement).
 */
class FichierChiffre
{
    public static function enregistrer(UploadedFile $fichier, string $dossier): array
    {
        $contenu = file_get_contents($fichier->getRealPath());
        $chemin = trim($dossier, '/') . '/' . bin2hex(random_bytes(16)) . '.enc';

        Storage::disk('local')->put($chemin, Crypt::encryptString(base64_encode($contenu)));

        return [
            'chemin' => $chemin,
            'empreinte' => hash('sha256', $contenu),
            'mime' => $fichier->getMimeType(),
            'nom' => mb_substr($fichier->getClientOriginalName(), 0, 200),
        ];
    }

    public static function lire(string $chemin): ?string
    {
        if (! Storage::disk('local')->exists($chemin)) {
            return null;
        }

        return base64_decode(Crypt::decryptString(Storage::disk('local')->get($chemin)));
    }

    public static function supprimer(?string $chemin): void
    {
        if ($chemin && Storage::disk('local')->exists($chemin)) {
            Storage::disk('local')->delete($chemin);
        }
    }
}
