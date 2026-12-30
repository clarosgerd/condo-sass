<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Third Party Services
    |--------------------------------------------------------------------------
    |
    | This file is for storing the credentials for third party services such
    | as Resend, Postmark, AWS, and more. This file provides the de facto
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

    // J2: push por Firebase Cloud Messaging. Ruta al JSON de la cuenta de servicio del proyecto
    // (fuera del repo); sin él, los avisos salen solo por correo.
    'fcm' => [
        'credentials' => env('FCM_CREDENTIALS'),
        // Push web: datos públicos de la app web del mismo proyecto de Firebase.
        'web' => [
            'api_key' => env('FCM_WEB_API_KEY'),
            'app_id' => env('FCM_WEB_APP_ID'),
            'sender_id' => env('FCM_WEB_SENDER_ID'),
            'vapid_key' => env('FCM_WEB_VAPID_KEY'),
        ],
    ],

    // SP6: lectura de facturas de servicios con Claude. Sin clave solo queda la carga a mano.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'utility_model' => env('UTILITY_EXTRACTOR_MODEL', 'claude-opus-5-6'),
    ],

];
