<?php

return [

    // URL of the React SPA, used in links sent by email (password reset, etc.).
    'frontend_url' => env('FRONTEND_URL', 'http://localhost:5173'),

    // Current Terms of Service / Privacy Notice version users must accept at registration.
    'terms_version' => env('SKILLSMAN_TERMS_VERSION', '2026-11-draft'),

    'otp' => [
        'ttl_minutes' => (int) env('SKILLSMAN_OTP_TTL_MINUTES', 5),
        'max_attempts' => (int) env('SKILLSMAN_OTP_MAX_ATTEMPTS', 5),
    ],

    // Session flag lifetime after a successful staff MFA challenge.
    'mfa' => [
        'session_minutes' => (int) env('SKILLSMAN_MFA_SESSION_MINUTES', 480),
    ],

    'marketplace' => [
        // Pilot policy: may a published provider be listed before any verification check?
        'allow_unverified_listing' => (bool) env('SKILLSMAN_ALLOW_UNVERIFIED_LISTING', true),
        // When a customer does not pick providers, invite up to this many matching providers.
        'auto_invite_limit' => (int) env('SKILLSMAN_AUTO_INVITE_LIMIT', 5),
        'max_invites_per_request' => 5,
        'max_quote_validity_days' => 30,
        'max_page_size' => 50,
        // Completed bookings are closed automatically after this many days without a dispute.
        'auto_close_after_days' => (int) env('SKILLSMAN_AUTO_CLOSE_DAYS', 7),
    ],

    // Pilot launch area. Supporting more LGAs is a data change, not a code change.
    'launch_lgas' => array_filter(explode(',', (string) env('SKILLSMAN_LAUNCH_LGAS', 'Abakaliki,Ebonyi,Izzi,Ezza North,Ezza South,Ikwo,Ishielu,Ohaukwu,Afikpo North,Afikpo South,Ohaozara,Onicha,Ivo'))),

    'uploads' => [
        'disk' => env('SKILLSMAN_PRIVATE_DISK', 'private'),
        'max_kb' => 5120,
        'verification_mimes' => ['application/pdf', 'image/jpeg', 'image/png'],
        'download_url_minutes' => 5,
    ],

    'sms' => [
        // 'log' writes messages to the local log and is refused outside local/testing.
        // Replace with a real provider driver before pilot.
        'driver' => env('SKILLSMAN_SMS_DRIVER', 'log'),
    ],

    'payments' => [
        // Online payment is conditional (PRD §8). Webhooks are rejected unless enabled.
        'enabled' => (bool) env('SKILLSMAN_PAYMENTS_ENABLED', false),
        'providers' => [
            'paystack' => [
                'secret' => env('PAYSTACK_SECRET_KEY'),
            ],
        ],
    ],
];
