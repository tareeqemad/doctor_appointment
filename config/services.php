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

    /*
    | Online card payments for clinic subscriptions. Off by default: clinics get a free trial
    | and the platform owner moves them to paid by hand (Platform → Clinics). Turn on once the
    | Stripe account, prices and webhooks are ready.
    */
    /*
    | Text messages to patients. 'log' (the default) sends nothing: it records that a text would have
    | gone out, without its words or the full number (no PHI in logs). Switch to the provider once
    | its account and BAA are in place.
    */
    // The model behind Pulse inside Vistora (texts). Patient data goes to it: the account needs a BAA.
    'anthropic' => [
        'key' => env('ANTHROPIC_API_KEY'),
        'model' => env('PULSE_MODEL', 'claude-opus-5-5'),
        'effort' => env('PULSE_EFFORT', 'medium'),
    ],

    'sms' => [
        // log: nothing is sent (development) · clinic: each clinic's own Twilio account (Settings → Texting)
        'driver' => env('SMS_DRIVER', 'log'),
        // a clinic's admins are emailed when its Twilio balance drops below this (in cents)
        'low_balance_cents' => (int) env('SMS_LOW_BALANCE_CENTS', 1000),
        // signs what the provider posts to /api/sms/* (SignedJsonWebhooks; a provider's own class may use its own key)
        'webhook_secret' => env('SMS_WEBHOOK_SECRET'),
        // the provider answers STOP / START / HELP itself: we only record the choice, and send no confirmation of our own
        'provider_answers_keywords' => (bool) env('SMS_PROVIDER_ANSWERS_KEYWORDS', false),
    ],

    // Vistora's OAuth client at Google (Google Cloud → APIs & Services → Credentials): a clinic signs in with
    // Google and its emails go from its own Gmail (Settings → Email). Redirect URI: {APP_URL}/settings/email/google/callback.
    // Unset: the clinic connects Google with an app password instead.
    'google' => [
        'client_id' => env('GOOGLE_CLIENT_ID'),
        'client_secret' => env('GOOGLE_CLIENT_SECRET'),
    ],

    // Vistora's app at Microsoft (Microsoft Entra → App registrations: any organization's accounts and personal
    // ones): a clinic on Microsoft 365 or Outlook.com signs in with Microsoft (Settings → Email), the only way
    // Microsoft lets email be sent for it now. Redirect URI: {APP_URL}/settings/email/microsoft/callback.
    'microsoft' => [
        'client_id' => env('MICROSOFT_CLIENT_ID'),
        'client_secret' => env('MICROSOFT_CLIENT_SECRET'),
    ],

    'stripe' => [
        'enabled' => (bool) env('STRIPE_ENABLED', false),
        'key' => env('STRIPE_KEY'),
        'secret' => env('STRIPE_SECRET'),
        'webhook_secret' => env('STRIPE_WEBHOOK_SECRET'),
    ],

    // What Vistora pays its providers per unit, in cents (fractions allowed: a text segment is ~0.8¢):
    // the platform console sets them against each clinic's revenue. Unset: the console says so.
    'usage_costs' => [
        'ai_minutes' => env('COST_AI_MINUTE_CENTS'),
        'sms_segments' => env('COST_SMS_SEGMENT_CENTS'),
    ],

    'slack' => [
        'notifications' => [
            'bot_user_oauth_token' => env('SLACK_BOT_USER_OAUTH_TOKEN'),
            'channel' => env('SLACK_BOT_USER_DEFAULT_CHANNEL'),
        ],
    ],

];
