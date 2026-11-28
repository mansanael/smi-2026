<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Mailgun, Postmark, AWS and more. This file provides the de facto
    | location for this type of information, allowing packages to have
    | a conventional file to locate the various service credentials.
    |
    */

    'postmark' => [
        'key' => env('POSTMARK_API_KEY'),
    ],

    'resend' => [
        'key' => env('RESEND_API_KEY'),
    ],

    'ses' => [
        'key' => env('AWS_ACCESS_KEY_ID'),
        'secret' => env('AWS_SECRET_ACCESS_KEY'),
        'region' => env('AWS_DEFAULT_REGION', 'us-east-1'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

    // API SMS Orange Sénégal — https://developer.orange.com/apis/sms-sn
    'orange_sms' => [
        'client_id' => env('ORANGE_SMS_CLIENT_ID'),
        'client_secret' => env('ORANGE_SMS_CLIENT_SECRET'),
        // Expéditeur imposé par Orange pour le Sénégal : +2210000
        'sender_address' => env('ORANGE_SMS_SENDER_ADDRESS', '+2210000'),
        // Nom d'expéditeur validé par Orange (11 caractères max), optionnel
        'sender_name' => env('ORANGE_SMS_SENDER_NAME'),
        'token_url' => 'https://api.orange.com/oauth/v3/token',
        'base_url' => 'https://api.orange.com/smsmessaging/v1',
    ],

    // Twilio — SMS, WhatsApp Business et appels vocaux
    'twilio' => [
        'account_sid' => env('TWILIO_ACCOUNT_SID'),
        'auth_token' => env('TWILIO_AUTH_TOKEN'),
        'sms_from' => env('TWILIO_SMS_FROM'),               // numéro ou Alphanumeric Sender ID
        'messaging_service_sid' => env('TWILIO_MESSAGING_SERVICE_SID'),
        'whatsapp_from' => env('TWILIO_WHATSAPP_FROM'),     // ex. +221XXXXXXXXX (numéro WhatsApp Business approuvé)
        'voice_from' => env('TWILIO_VOICE_FROM'),           // numéro Twilio capable d'appeler
        // Modèles WhatsApp approuvés par Meta (Content SID "HX…"), requis hors fenêtre de 24 h
        'templates' => [
            'rappel' => env('TWILIO_WA_TEMPLATE_RAPPEL'),
            'recu' => env('TWILIO_WA_TEMPLATE_RECU'),
            'tour' => env('TWILIO_WA_TEMPLATE_TOUR'),
            'lien_paiement' => env('TWILIO_WA_TEMPLATE_LIEN_PAIEMENT'),
            'escalade' => env('TWILIO_WA_TEMPLATE_ESCALADE'),
        ],
        'base_url' => 'https://api.twilio.com/2010-04-01',
    ],

    // PayDunya (production) — https://developers.paydunya.com
    'paydunya' => [
        'master_key' => env('PAYDUNYA_MASTER_KEY'),
        'private_key' => env('PAYDUNYA_PRIVATE_KEY'),
        'token' => env('PAYDUNYA_TOKEN'),
        'base_url' => 'https://app.paydunya.com/api/v1',
        'store_name' => env('PAYDUNYA_STORE_NAME', env('TONTINE_NOM_SERVICE', 'Tontine')),
        'store_phone' => env('PAYDUNYA_STORE_PHONE'),
        'channels' => [
            'wave' => env('PAYDUNYA_CANAL_WAVE', 'wave-senegal'),
            'orange_money' => env('PAYDUNYA_CANAL_ORANGE', 'orange-money-senegal'),
            'free_money' => env('PAYDUNYA_CANAL_FREE', 'free-money-senegal'),
        ],
    ],

    // PayTech (production) — https://docs.intech.sn/doc_paytech.php
    'paytech' => [
        'api_key' => env('PAYTECH_API_KEY'),
        'api_secret' => env('PAYTECH_API_SECRET'),
        'base_url' => 'https://paytech.sn/api',
        'target' => [
            'wave' => 'Wave',
            'orange_money' => 'Orange Money',
            'free_money' => 'Free Money',
        ],
    ],

];
