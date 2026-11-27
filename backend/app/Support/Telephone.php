<?php

namespace App\Support;

/**
 * Normalisation des numéros sénégalais au format E.164 (+221XXXXXXXXX).
 */
class Telephone
{
    /** Préfixes mobiles au Sénégal : 70 (Expresso), 71, 75/76 (Free), 77/78 (Orange). */
    public const REGEX_MOBILE_SN = '/^\+2217[015678]\d{7}$/';

    public static function normaliser(?string $numero): ?string
    {
        if ($numero === null) {
            return null;
        }

        $chiffres = preg_replace('/[^\d+]/', '', trim($numero));

        if (str_starts_with($chiffres, '00')) {
            $chiffres = '+' . substr($chiffres, 2);
        }

        if (preg_match('/^\d{9}$/', $chiffres)) {
            $chiffres = '+221' . $chiffres;
        } elseif (preg_match('/^221\d{9}$/', $chiffres)) {
            $chiffres = '+' . $chiffres;
        }

        return $chiffres;
    }

    public static function estMobileSenegalais(?string $numero): bool
    {
        return $numero !== null && preg_match(self::REGEX_MOBILE_SN, $numero) === 1;
    }

    public static function masquer(string $numero): string
    {
        return strlen($numero) > 6 ? substr($numero, 0, 6) . str_repeat('•', strlen($numero) - 8) . substr($numero, -2) : $numero;
    }
}
