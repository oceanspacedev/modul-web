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

    'gemini' => [
        'api_key' => env('GEMINI_API_KEY'),
        'model' => env('GEMINI_MODEL', 'gemini-3.5-flash-lite'),
    ],

    'whatsapp' => [
        // An empty WAG_URL= line still falls back to WagHub.
        'url' => env('WAG_URL') ?: 'https://waghub.mekayastudio.com',
        'token' => env('WAG_TOKEN'),
    ],

    // Sumber data karyawan (REST API DnD /api/v1). Token Sanctum akun super admin DnD, atau login & password
    // akun tersebut agar token diminta otomatis.
    'dnd' => [
        'url' => env('DND_API_URL'),
        'token' => env('DND_API_TOKEN'),
        'login' => env('DND_API_LOGIN'),
        'password' => env('DND_API_PASSWORD'),
        'sync_time' => env('DND_SYNC_TIME', '01:00'),
    ],

    // Integrasi helpdesk (Permintaan Dokumen): token Bearer yang dipakai helpdesk memanggil /api/helpdesk/v1, serta URL
    // dan rahasia HMAC webhook ticket.updated ke helpdesk. Token kosong = API menolak semua panggilan; URL/rahasia
    // kosong = webhook tidak dikirim.
    'helpdesk' => [
        'api_token' => env('HELPDESK_API_TOKEN'),
        'webhook_url' => env('HELPDESK_WEBHOOK_URL'),
        'webhook_secret' => env('HELPDESK_WEBHOOK_SECRET'),
    ],

];
