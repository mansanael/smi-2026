<?php

namespace App\Console\Commands;

use App\Models\OtpCode;
use App\Models\Tresorier;
use App\Services\AuditService;
use App\Support\Telephone;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Hash;

/**
 * Accès administrateur du serveur : génère un code de connexion à usage
 * unique, affiché dans le terminal au lieu d'être envoyé par SMS.
 * Utilisable uniquement par la personne qui a la main sur le serveur
 * (aucune route web ne permet de l'obtenir). La connexion normale par SMS
 * reste inchangée pour tout le monde. Chaque usage est inscrit au registre.
 */
class AccesAdmin extends Command
{
    protected $signature = 'tontine:acces {telephone : numéro de la trésorière, ex. 771234567} {--minutes=10 : durée de validité du lien}';

    protected $description = "Génère un lien de connexion à usage unique (administration du serveur, sans SMS)";

    public function handle(): int
    {
        $telephone = Telephone::normaliser($this->argument('telephone'));
        if (! Telephone::estMobileSenegalais($telephone)) {
            $this->error('Numéro mobile sénégalais invalide (ex. 771234567).');

            return self::FAILURE;
        }

        $minutes = max(1, min(60, (int) $this->option('minutes')));
        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        OtpCode::where('telephone', $telephone)->whereNull('utilise_le')->update(['utilise_le' => now()]);
        OtpCode::create([
            'telephone' => $telephone,
            'code_hash' => Hash::make($code),
            'expire_le' => now()->addMinutes($minutes),
            'ip' => 'console',
        ]);

        $tresorier = Tresorier::where('telephone', $telephone)->first();
        AuditService::log('code_acces_admin',
            "Code de connexion généré depuis le terminal du serveur (administration, sans SMS) pour {$telephone}, valable {$minutes} min",
            'tresoriers', $tresorier?->id, $tresorier?->id, 'Administrateur du serveur');

        $lien = config('tontine.frontend_url') . '/?' . http_build_query(['telephone' => $telephone, 'code' => $code]);

        $this->newLine();
        $this->info("Lien de connexion à usage unique (valable {$minutes} min) :");
        $this->line($lien);
        $this->newLine();
        $this->line("Ou saisissez le code {$code} pour le numéro {$telephone}.");
        $this->comment('Ce lien donne accès au compte : ne le partagez pas.');

        return self::SUCCESS;
    }
}
