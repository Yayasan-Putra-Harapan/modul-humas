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

    'mdm' => [
        'base_url' => env('MDM_API_BASE_URL', ''),
        'token' => env('MDM_API_TOKEN', ''),
    ],

    'wali_murid' => [
        'base_url'       => env('WALI_MURID_API_BASE_URL'),
        'token'          => env('PORTAL_API_KEY') ?: env('WALI_MURID_API_TOKEN', 'humas-wali-murid-integration-secret'),
        'webhook_url'    => env('PORTAL_WEBHOOK_URL') ?: env('WALI_MURID_WEBHOOK_URL'),
        'webhook_secret' => env('PORTAL_WEBHOOK_SECRET') ?: env('WALI_MURID_WEBHOOK_SECRET'),
        'webhook_async'  => filter_var(env('PORTAL_WEBHOOK_ASYNC', env('WALI_MURID_WEBHOOK_ASYNC', false)), FILTER_VALIDATE_BOOLEAN),
    ],

];