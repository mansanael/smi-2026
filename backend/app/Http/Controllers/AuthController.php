<?php

namespace App\Http\Controllers;

use App\Models\OtpCode;
use App\Models\Tresorier;
use App\Services\AuditService;
use App\Services\Messagerie\FournisseurNonConfigure;
use App\Services\NotificationService;
use App\Support\Telephone;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Connexion par numéro de téléphone + code OTP reçu par SMS.
 */
class AuthController extends Controller
{
    public function demanderCode(Request $request, NotificationService $notifications)
    {
        $telephone = $this->telephoneValide($request);
        $cfg = config('tontine.otp');

        $cleTel = 'otp-envoi:' . $telephone;
        $cleIp = 'otp-envoi-ip:' . $request->ip();
        if (RateLimiter::tooManyAttempts($cleTel, $cfg['envois_max_par_heure']) || RateLimiter::tooManyAttempts($cleIp, 20)) {
            $attente = max(RateLimiter::availableIn($cleTel), 60);

            return response()->json([
                'message' => 'Trop de demandes de code. Réessayez dans ' . ceil($attente / 60) . ' minute(s).',
            ], 429);
        }

        // Délai minimum de 30 s entre deux envois au même numéro
        $dernier = OtpCode::where('telephone', $telephone)->latest('id')->first();
        if ($dernier && $dernier->created_at->gt(now()->subSeconds(30))) {
            return response()->json(['message' => 'Un code vient d’être envoyé. Patientez 30 secondes avant d’en redemander un.'], 429);
        }

        $code = str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);

        try {
            $resultat = $notifications->envoyerOtp($telephone, $code, $cfg['validite_minutes']);
        } catch (FournisseurNonConfigure $e) {
            Log::critical('Envoi OTP impossible : ' . $e->getMessage());

            return response()->json(['message' => "Le service SMS n'est pas configuré sur le serveur. Contactez l'administrateur."], 503);
        }

        if (! $resultat->succes) {
            Log::error('Échec envoi OTP', ['telephone' => Telephone::masquer($telephone), 'erreur' => $resultat->erreur]);

            return response()->json(['message' => "Le SMS n'a pas pu être envoyé. Vérifiez le numéro et réessayez."], 502);
        }

        RateLimiter::hit($cleTel, 3600);
        RateLimiter::hit($cleIp, 3600);

        OtpCode::where('telephone', $telephone)->whereNull('utilise_le')->update(['utilise_le' => now()]);
        OtpCode::create([
            'telephone' => $telephone,
            'code_hash' => Hash::make($code),
            'expire_le' => now()->addMinutes($cfg['validite_minutes']),
            'ip' => $request->ip(),
        ]);

        return response()->json([
            'message' => 'Code envoyé par SMS au ' . Telephone::masquer($telephone) . '.',
            'telephone' => $telephone,
            'validite_minutes' => $cfg['validite_minutes'],
        ]);
    }

    public function verifierCode(Request $request)
    {
        $telephone = $this->telephoneValide($request);
        $request->validate(['code' => ['required', 'digits:6']], ['code.digits' => 'Le code contient 6 chiffres.']);

        $otp = OtpCode::where('telephone', $telephone)->whereNull('utilise_le')
            ->where('expire_le', '>', now())->latest('id')->first();

        if (! $otp) {
            return response()->json(['message' => 'Code expiré. Demandez un nouveau code.'], 422);
        }

        if ($otp->tentatives >= config('tontine.otp.tentatives_max')) {
            $otp->forceFill(['utilise_le' => now()])->save();

            return response()->json(['message' => 'Trop de tentatives. Demandez un nouveau code.'], 429);
        }

        if (! Hash::check($request->input('code'), $otp->code_hash)) {
            $otp->increment('tentatives');
            $restant = config('tontine.otp.tentatives_max') - $otp->tentatives;

            return response()->json(['message' => "Code incorrect. Il vous reste {$restant} essai(s)."], 422);
        }

        $otp->forceFill(['utilise_le' => now()])->save();

        $tresorier = Tresorier::firstOrCreate(['telephone' => $telephone]);
        $nouveau = $tresorier->wasRecentlyCreated;
        $tresorier->forceFill([
            'telephone_verifie_le' => $tresorier->telephone_verifie_le ?? now(),
            'derniere_connexion' => now(),
        ])->save();
        $tresorier->configurationNotifications();

        $token = $tresorier->createToken('session', ['*'], now()->addDays(config('tontine.session_jours')))->plainTextToken;

        AuditService::log($nouveau ? 'creation_compte' : 'connexion',
            $nouveau ? 'Création du compte trésorier·e et première connexion' : 'Connexion par code SMS',
            'tresoriers', $tresorier->id, $tresorier->id, $tresorier->nomAffiche());

        return response()->json([
            'token' => $token,
            'tresorier' => $tresorier,
            'nouveau_compte' => $nouveau || ! $tresorier->nom,
        ]);
    }

    public function moi(Request $request)
    {
        return response()->json($request->user());
    }

    public function profil(Request $request)
    {
        $data = $request->validate(['nom' => ['required', 'string', 'min:2', 'max:100']]);
        $request->user()->update($data);
        AuditService::log('modification_profil', "Nom du compte : {$data['nom']}", 'tresoriers', $request->user()->id);

        return response()->json($request->user()->fresh());
    }

    public function deconnexion(Request $request)
    {
        $request->user()->currentAccessToken()?->delete();

        return response()->json(['message' => 'Déconnexion réussie.']);
    }

    private function telephoneValide(Request $request): string
    {
        $request->validate(['telephone' => ['required', 'string', 'max:25']]);
        $telephone = Telephone::normaliser($request->input('telephone'));

        if (! Telephone::estMobileSenegalais($telephone)) {
            throw ValidationException::withMessages([
                'telephone' => 'Numéro mobile sénégalais invalide (ex. 77 123 45 67).',
            ]);
        }

        return $telephone;
    }
}
