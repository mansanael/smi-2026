<?php

namespace App\Http\Controllers;

use App\Models\Cotisation;
use App\Models\Membre;
use App\Models\Pot;
use App\Models\Tour;
use Illuminate\Support\Facades\Auth;

abstract class Controller
{
    protected function autoriserPot(Pot $pot): Pot
    {
        abort_unless((int) $pot->tresorier_id === (int) Auth::id(), 403, 'Cette tontine ne vous appartient pas.');

        return $pot;
    }

    protected function autoriserMembre(Membre $membre): Membre
    {
        abort_unless($membre->appartientA(Auth::id()), 403, "Ce membre n'appartient pas à vos tontines.");

        return $membre;
    }

    protected function autoriserCotisation(Cotisation $c): Cotisation
    {
        abort_unless((int) $c->pot?->tresorier_id === (int) Auth::id(), 403, 'Paiement non autorisé.');

        return $c;
    }

    protected function autoriserTour(Tour $t): Tour
    {
        abort_unless((int) $t->pot?->tresorier_id === (int) Auth::id(), 403, 'Tour non autorisé.');

        return $t;
    }

    protected function pdf(string $contenu, string $nom, bool $inline = false)
    {
        return response($contenu, 200, [
            'Content-Type' => 'application/pdf',
            'Content-Disposition' => ($inline ? 'inline' : 'attachment') . '; filename="' . $nom . '"',
            'Cache-Control' => 'no-store, private',
        ]);
    }
}
