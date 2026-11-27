<?php

namespace App\Services;

use App\Models\Cotisation;
use App\Models\Membre;
use App\Models\Pot;
use App\Models\Tour;

/**
 * Textes envoyés aux membres : français simple, phrases courtes.
 * Chaque méthode renvoie [texte libre, variables du modèle WhatsApp].
 * Les variables numérotées correspondent aux modèles à faire approuver
 * par Meta (voir README, section « Modèles WhatsApp »).
 */
class Messages
{
    public static function fcfa(int|float $montant): string
    {
        return number_format((float) $montant, 0, ',', ' ') . ' FCFA';
    }

    private static function service(): string
    {
        return (string) config('tontine.nom_service');
    }

    public static function otp(string $code, int $minutes): string
    {
        return self::service() . " : votre code de connexion est {$code}. Il expire dans {$minutes} min. Ne le donnez à personne.";
    }

    public static function rappel(Membre $m, Pot $pot, int $reste, string $dateLimite): array
    {
        $texte = "Bonjour {$m->nom}, rappel de la tontine « {$pot->nom} » : il reste "
            . self::fcfa($reste) . " à payer (échéance du {$dateLimite}). Merci de régler auprès de la trésorière.";

        return [$texte, ['1' => $m->nom, '2' => $pot->nom, '3' => self::fcfa($reste), '4' => $dateLimite]];
    }

    public static function lienPaiement(Membre $m, Cotisation $c, string $lien): array
    {
        $texte = "Bonjour {$m->nom}, pour payer votre cotisation de " . self::fcfa($c->montant)
            . " (tontine « {$c->pot->nom} ») par {$c->libelleMode()}, ouvrez ce lien : {$lien}";

        return [$texte, ['1' => $m->nom, '2' => self::fcfa($c->montant), '3' => $c->pot->nom, '4' => $lien]];
    }

    public static function recu(Membre $m, Cotisation $c, string $lienRecu): array
    {
        $date = $c->date_paiement?->format('d/m/Y H:i') ?? now()->format('d/m/Y H:i');
        $texte = "Reçu {$c->reference} : {$m->nom} a payé " . self::fcfa($c->montant)
            . " ({$c->libelleMode()}) le {$date} pour la tontine « {$c->pot->nom} ». Reçu PDF : {$lienRecu}";

        return [$texte, ['1' => $m->nom, '2' => self::fcfa($c->montant), '3' => $c->pot->nom, '4' => $c->reference, '5' => $lienRecu]];
    }

    public static function annonceTour(Membre $m, Pot $pot, Tour $tour, int $montantPrevu): array
    {
        $date = $tour->date_prevue->format('d/m/Y');
        $texte = "Bonne nouvelle {$m->nom} ! Votre tour dans la tontine « {$pot->nom} » est prévu le {$date}. "
            . "Montant prévu : " . self::fcfa($montantPrevu) . ". Après votre tour, continuez à cotiser jusqu'à la fin du cycle.";

        return [$texte, ['1' => $m->nom, '2' => $pot->nom, '3' => $date, '4' => self::fcfa($montantPrevu)]];
    }

    public static function versementTour(Membre $m, Pot $pot, Tour $tour, string $lienPreuve): array
    {
        $texte = "{$m->nom}, vous avez reçu " . self::fcfa((int) $tour->montant_verse) . " de la tontine « {$pot->nom} » le "
            . $tour->verse_le->format('d/m/Y') . ". Attestation : {$lienPreuve}. Vous devez continuer vos cotisations jusqu'à la fin du cycle.";

        return [$texte, ['1' => $m->nom, '2' => self::fcfa((int) $tour->montant_verse), '3' => $pot->nom, '4' => $lienPreuve]];
    }

    public static function escalade(Membre $m, Pot $pot, int $reste, int $jours): array
    {
        $texte = "URGENT {$m->nom} : votre cotisation à la tontine « {$pot->nom} » a {$jours} jours de retard. "
            . "Reste à payer : " . self::fcfa($reste) . ". Contactez votre trésorière aujourd'hui.";

        return [$texte, ['1' => $m->nom, '2' => $pot->nom, '3' => self::fcfa($reste)]];
    }

    public static function appelVocal(Membre $m, Pot $pot, int $reste): string
    {
        $montant = number_format($reste, 0, ',', ' ');

        return "Bonjour {$m->nom}. Ici la trésorière de la tontine {$pot->nom}. Votre cotisation est en retard. "
            . "Il reste {$montant} francs CFA à payer. Merci de régulariser rapidement.";
    }
}
