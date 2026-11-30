<?php

/*
| Configuration de l'application de tontine.
| Toutes les clés réelles se renseignent dans le fichier .env (jamais dans le code).
*/

return [

    // URL publique du site trésorier (frontend React), utilisée pour les redirections de paiement.
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:5173'), '/'),

    // Nom affiché dans les SMS / WhatsApp / reçus
    'nom_service' => env('TONTINE_NOM_SERVICE', 'Tontine'),

    'otp' => [
        'longueur' => 6,
        'validite_minutes' => (int) env('OTP_VALIDITE_MINUTES', 5),
        'tentatives_max' => 5,
        'envois_max_par_heure' => (int) env('OTP_ENVOIS_MAX_PAR_HEURE', 5),
    ],

    // Durée de validité d'une session trésorier·e (jours)
    'session_jours' => (int) env('SESSION_JOURS', 30),

    // Validité des liens de reçu envoyés aux membres (jours)
    'lien_recu_jours' => (int) env('LIEN_RECU_JOURS', 90),

    /*
    | Fournisseur SMS : "orange" (API SMS Orange Sénégal) ou "twilio".
    | WhatsApp et appels vocaux passent par Twilio.
    */
    'sms_driver' => env('SMS_DRIVER', 'orange'),

    /*
    | Agrégateur Mobile Money : "paydunya" ou "paytech".
    */
    'paiement_fournisseur' => env('PAIEMENT_FOURNISSEUR', 'paydunya'),

    /*
    | Durée de conservation des pièces d'identité et photos (loi n° 2008-12) :
    | elles sont détruites automatiquement N mois après l'archivage du pot.
    */
    'conservation_pieces_mois' => (int) env('CONSERVATION_PIECES_MOIS', 12),
];
