<?php

return [
    /*
    |--------------------------------------------------------------------------
    | Dedicated Trial Eligibility HMAC Key & Versioning
    |--------------------------------------------------------------------------
    |
    | Used exclusively for deterministic HMAC-SHA256 hashing of normalized
    | email, TIN, and business registration numbers in `trial_histories`.
    | Never share or fall back to APP_KEY so rotating APP_KEY never breaks
    | trial eligibility history.
    |
    | Must be at least 32 bytes (256 bits), e.g. base64:<44-char-base64>.
    |
    */
    'key' => env('TRIAL_ELIGIBILITY_KEY'),

    'key_version' => (int) env('TRIAL_ELIGIBILITY_KEY_VERSION', 1),

    /*
    | Optional JSON map of retired key versions for zero-downtime key rotation:
    | e.g. TRIAL_ELIGIBILITY_LEGACY_KEYS='{"1":"base64:..."}'
    */
    'legacy_keys' => json_decode((string) env('TRIAL_ELIGIBILITY_LEGACY_KEYS', '{}'), true) ?: [],

    'min_key_bytes' => 32,
];
