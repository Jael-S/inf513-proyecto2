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
    'catalog_api' => [
        'url' => env('CATALOG_API_URL', 'https://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/catalogo'),
        'token' => env('CATALOG_API_TOKEN'),
    ],
    'enrollment_api' => [
        'url' => env('ENROLLMENT_API_URL', 'https://www.tecnoweb.org.bo/inf513/grupo06sc/proyecto2/api/v1/matriculas'),
        'token' => env('ENROLLMENT_API_TOKEN'),
    ],
    'crm_webhook' => [
        'require_token' => filter_var(env('CRM_WEBHOOK_REQUIERE_TOKEN', false), FILTER_VALIDATE_BOOLEAN),
        'token' => env('CRM_WEBHOOK_TOKEN'),
    ],
];
