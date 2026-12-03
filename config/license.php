<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Server Asymmetric Signing Keys (ECDSA P-256 / SHA-256)
    |--------------------------------------------------------------------------
    | Private keys stay strictly on the server (via ENV or storage/app/private).
    | Public keys may be distributed to the Windows Print Agent for offline
    | certificate, lease, and update-manifest signature verification.
    */
    'signing_key_id' => env('LICENSE_SIGNING_KEY_ID', 'pk-ecdsa-v1'),
    'signing_private_key' => env('LICENSE_SIGNING_PRIVATE_KEY'),
    'signing_public_keys' => array_filter([
        env('LICENSE_SIGNING_KEY_ID', 'pk-ecdsa-v1') => env('LICENSE_SIGNING_PUBLIC_KEY'),
        env('LICENSE_PREVIOUS_KEY_ID', 'pk-ecdsa-prev') => env('LICENSE_PREVIOUS_PUBLIC_KEY'),
    ]),
    'key_storage_dir' => storage_path('app/private/license-keys'),

    /*
    |--------------------------------------------------------------------------
    | Peppers & Key Encryption
    |--------------------------------------------------------------------------
    | Dedicated pepper/encryption keys reduce blast radius if APP_KEY leaks.
    */
    'pepper' => env('LICENSE_TOKEN_PEPPER') ?: env('APP_KEY'),
    'encryption_key' => env('LICENSE_ENCRYPTION_KEY'),

    /*
    |--------------------------------------------------------------------------
    | Security Policies & TTLs
    |--------------------------------------------------------------------------
    */
    'challenge_ttl_seconds' => (int) env('LICENSE_CHALLENGE_TTL', 120),
    'token_ttl_days' => (int) env('DEVICE_TOKEN_TTL_DAYS', 90),
    'certificate_ttl_days' => (int) env('LICENSE_CERT_TTL_DAYS', 30),
    'default_offline_grace_hours' => (int) env('LICENSE_OFFLINE_GRACE_HOURS', 48),
    'require_https_api' => filter_var(env('LICENSE_REQUIRE_HTTPS_API', false), FILTER_VALIDATE_BOOLEAN),
    'storage_reservation_ttl_minutes' => (int) env('STORAGE_RESERVATION_TTL_MINUTES', 15),
    'min_agent_version' => env('MIN_SUPPORTED_AGENT_VERSION', '1.0.0'),
];
