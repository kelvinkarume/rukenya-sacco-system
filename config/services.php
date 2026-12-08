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

    'mpesa' => [
        'env' => env('MPESA_ENV', 'sandbox'),
        'shortcode' => env('MPESA_SHORTCODE'),
        'passkey' => env('MPESA_LIPA_NA_MPESA_ONLINE_PASSKEY'),
        'key' => env('MPESA_CONSUMER_KEY'),
        'secret' => env('MPESA_CONSUMER_SECRET'),
        'callback_token' => env('MPESA_CALLBACK_TOKEN'),
        'callback' => env('MPESA_CALLBACK_URL', env('APP_URL') . '/webhook/mpesa-callback'),
        'b2c_shortcode' => env('MPESA_B2C_SHORTCODE'),
        'b2c_initiator' => env('MPESA_B2C_INITIATOR'),
        'b2c_security_credential' => env('MPESA_B2C_SECURITY_CREDENTIAL'),
        'b2c_result_callback' => env('MPESA_B2C_RESULT_CALLBACK_URL', env('APP_URL') . '/webhook/mpesa-b2c-callback'),
        'b2c_timeout_callback' => env('MPESA_B2C_TIMEOUT_CALLBACK_URL', env('APP_URL') . '/webhook/mpesa-b2c-timeout'),
    ],
];
