<?php

namespace App\Services;

use App\Models\Membre;
use App\Models\Pot;
use App\Models\Tour;
use Illuminate\Support\Facades\DB;

/**
 * Planification des tours de bénéfice : l'ordre des membres détermine
 * l'échéance à laquelle chacun reçoit le pot. Les tours déjà versés ne
 * sont jamais modifiés.
 */
class PlanningService
{
    public static function synchroniser(Pot $pot): void
    {
        DB::transaction(function () use ($pot) {
            $b = max(1, (int) $pot->beneficiaires_par_tour);

            $membres = $pot->membresActifs()->orderBy('ordre_tour')->orderBy('id')->get();

            // Renumérotation continue de l'ordre (1, 2, 3…)
            foreach ($membres->values() as $i => $membre) {
                if ($membre->ordre_tour !== $i + 1) {
                    $membre->forceFill(['ordre_tour' => $i + 1])->saveQuietly();
                }
            }

            // Tours non encore versés des membres archivés : supprimés
            Tour::where('pot_id', $pot->id)->whereNull('verse_le')
                ->whereNotIn('membre_id', $membres->pluck('id'))->delete();

            foreach ($membres->values() as $i => $membre) {
                $numero = intdiv($i, $b) + 1;
                $tour = Tour::firstOrNew(['pot_id' => $pot->id, 'membre_id' => $membre->id]);

                if ($tour->verse_le) {
                    continue; // historique figé
                }

                $date = $pot->dateEcheance($numero)->toDateString();
                if (! $tour->exists || $tour->numero !== $numero || $tour->date_prevue?->toDateString() !== $date) {
                    $tour->fill(['numero' => $numero, 'date_prevue' => $date]);
                    if ($tour->isDirty('numero')) {
                        $tour->annonce_le = null;
                    }
                    $tour->save();
                }
            }
        });
    }

    /** Montant théorique remis à un bénéficiaire à son tour. */
    public static function montantTour(Pot $pot): int
    {
        $nb = $pot->membresActifs()->count();
        $b = max(1, (int) $pot->beneficiaires_par_tour);

        return (int) floor(($pot->montant * $nb) / $b);
    }

    public static function deplacer(Membre $membre, int $nouvelOrdre): void
    {
        $pot = $membre->pot;
        $ids = $pot->membresActifs()->orderBy('ordre_tour')->orderBy('id')->pluck('id')->all();
        $ids = array_values(array_diff($ids, [$membre->id]));
        array_splice($ids, max(0, min(count($ids), $nouvelOrdre - 1)), 0, [$membre->id]);

        foreach ($ids as $i => $id) {
            Membre::whereKey($id)->update(['ordre_tour' => $i + 1]);
        }

        self::synchroniser($pot->fresh());
    }
}
