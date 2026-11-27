<?php

namespace App\Console\Commands;

use App\Models\ConfigurationNotification;
use App\Models\Membre;
use App\Models\NotificationEnvoyee;
use App\Models\Pot;
use App\Services\AuditService;
use App\Services\Messages;
use App\Services\NotificationService;
use App\Services\PlanningService;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;

/**
 * F6 — Envoi automatique, à l'heure choisie par chaque trésorière :
 *   - annonce du tour au bénéficiaire (3 jours avant) ;
 *   - rappel la veille de l'échéance (tontines hebdo / mensuelles) ;
 *   - rappel des membres qui doivent de l'argent ;
 *   - escalade (WhatsApp + SMS) après N jours de retard, puis appel vocal
 *     si l'option est activée et que le membre a déjà reçu son tour
 *     (risque de fuite) ou que le retard est critique.
 */
class EnvoyerRappels extends Command
{
    protected $signature = 'tontine:rappels {--force : ignorer l\'heure de rappel configurée}';

    protected $description = 'Rappels de cotisation, annonces de tour et escalades automatiques';

    public function handle(NotificationService $notifications): int
    {
        $heure = (int) now()->format('G');
        $aujourdhui = CarbonImmutable::today();
        $compteur = ['rappel' => 0, 'tour' => 0, 'escalade' => 0, 'appel' => 0];

        $pots = Pot::with(['membresActifs.tour', 'membresActifs.pot', 'tresorier'])
            ->where('archive', false)->where('rappels_auto', true)->get();

        foreach ($pots as $pot) {
            $config = ConfigurationNotification::firstOrCreate(['tresorier_id' => $pot->tresorier_id]);
            if (! $this->option('force') && $config->heure_rappel !== $heure) {
                continue;
            }

            PlanningService::synchroniser($pot);
            $pot->load('membresActifs.tour');

            foreach ($pot->membresActifs as $membre) {
                $this->annoncerTour($membre, $pot, $aujourdhui, $notifications, $compteur);
                $this->relancer($membre, $pot, $config, $aujourdhui, $notifications, $compteur);
            }
        }

        $this->info(sprintf('Rappels : %d · Annonces de tour : %d · Escalades : %d · Appels : %d',
            $compteur['rappel'], $compteur['tour'], $compteur['escalade'], $compteur['appel']));

        return self::SUCCESS;
    }

    private function annoncerTour(Membre $m, Pot $pot, CarbonImmutable $jour, NotificationService $n, array &$compteur): void
    {
        $tour = $m->tour;
        if (! $tour || $tour->verse_le || $tour->annonce_le) {
            return;
        }

        $joursAvant = (int) $jour->diffInDays($tour->date_prevue, false);
        $seuil = $pot->periode === 'quotidienne' ? 1 : 3;
        if ($joursAvant < 0 || $joursAvant > $seuil) {
            return;
        }

        [$texte, $vars] = Messages::annonceTour($m, $pot, $tour, PlanningService::montantTour($pot));
        $n->notifierMembre($m, 'tour', $texte, $vars);
        $tour->forceFill(['annonce_le' => now()])->save();
        AuditService::log('annonce_tour', "Annonce automatique du tour n° {$tour->numero} à « {$m->nom} »", 'tours', $tour->id, $pot->tresorier_id);
        $compteur['tour']++;
    }

    private function relancer(Membre $m, Pot $pot, ConfigurationNotification $config, CarbonImmutable $jour, NotificationService $n, array &$compteur): void
    {
        $s = $m->situation($jour);
        $montant = max(1, (int) $pot->montant);

        // Veille d'échéance (hebdo / mensuelle) : le membre ne sera pas à jour demain
        if ($pot->periode !== 'quotidienne' && $s['echeances_echues'] < $pot->nombreEcheances()) {
            $prochaine = $pot->dateEcheance($s['echeances_echues'] + 1);
            $duDemain = $montant * ($s['echeances_echues'] + 1);
            if ($jour->addDay()->isSameDay($prochaine) && $s['montant_paye'] < $duDemain && ! $this->dejaEnvoye($m, 'rappel', 1)) {
                [$texte, $vars] = Messages::rappel($m, $pot, $duDemain - $s['montant_paye'], $prochaine->format('d/m/Y'));
                $n->notifierMembre($m, 'rappel', $texte, $vars);
                $compteur['rappel']++;

                return;
            }
        }

        if ($s['reste_a_payer'] <= 0) {
            return;
        }

        $echeanceDue = $pot->dateEcheance(intdiv($s['montant_paye'], $montant) + 1);

        // Escalade après N jours de retard (une fois par semaine)
        if ($s['jours_retard'] >= $config->jours_avant_escalade) {
            if (! $this->dejaEnvoye($m, 'escalade', 7)) {
                [$texte, $vars] = Messages::escalade($m, $pot, $s['reste_a_payer'], $s['jours_retard']);
                $n->notifierMembre($m, 'escalade', $texte, $vars, null, true);
                AuditService::log('escalade_auto', "Escalade automatique : « {$m->nom} » a {$s['jours_retard']} jours de retard ("
                    . Messages::fcfa($s['reste_a_payer']) . ')', 'membres', $m->id, $pot->tresorier_id);
                $compteur['escalade']++;
            }

            $critique = $s['statut_tour'] === 'a_recu' || $s['jours_retard'] >= 2 * $config->jours_avant_escalade;
            if ($config->appel_vocal_critique && $critique && ! $this->dejaEnvoye($m, 'escalade', 7, 'appel')) {
                $n->appelerMembre($m, Messages::appelVocal($m, $pot, $s['reste_a_payer']));
                AuditService::log('escalade_appel', "Appel vocal automatique à « {$m->nom} » (retard critique"
                    . ($s['statut_tour'] === 'a_recu' ? ', a déjà reçu son tour' : '') . ')', 'membres', $m->id, $pot->tresorier_id);
                $compteur['appel']++;
            }

            return;
        }

        // Rappel simple : jour de l'échéance, puis tous les 2 à 3 jours tant que rien n'est payé
        $intervalle = $pot->periode === 'mensuelle' ? 3 : 2;
        if (! $this->dejaEnvoye($m, 'rappel', $intervalle) && ! $this->dejaEnvoye($m, 'escalade', $intervalle)) {
            [$texte, $vars] = Messages::rappel($m, $pot, $s['reste_a_payer'], $echeanceDue->format('d/m/Y'));
            $n->notifierMembre($m, 'rappel', $texte, $vars);
            $compteur['rappel']++;
        }
    }

    private function dejaEnvoye(Membre $m, string $type, int $jours, ?string $canal = null): bool
    {
        return NotificationEnvoyee::where('membre_id', $m->id)->where('type', $type)
            ->when($canal, fn ($q) => $q->where('canal', $canal), fn ($q) => $q->where('canal', '!=', 'appel'))
            ->where('created_at', '>', now()->subDays($jours)->addHour())
            ->exists();
    }
}
