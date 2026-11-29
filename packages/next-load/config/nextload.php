<?php

/**
 * Merged into config('services.nextload') when the package is installed.
 * Credentials stay server-side only (env).
 */
return [
    'enabled' => filter_var(env('NEXTLOAD_ENABLED', false), FILTER_VALIDATE_BOOL),
    'base_url' => rtrim((string) env('NEXTLOAD_BASE_URL', 'https://stg.next-load.com/APIS/V1/'), '/').'/',
    'email' => env('NEXTLOAD_EMAIL'),
    'password' => env('NEXTLOAD_PASSWORD'),
    'security_code' => env('NEXTLOAD_SECURITY_CODE'),
    'timeout' => (int) env('NEXTLOAD_TIMEOUT', 30),
    'low_balance' => (string) env('NEXTLOAD_LOW_BALANCE', '0'),
    'exchange_rate' => (string) env('NEXTLOAD_EXCHANGE_RATE', '1'),
    'allow_loss' => filter_var(env('NEXTLOAD_ALLOW_LOSS', false), FILTER_VALIDATE_BOOL),
    'diagnostics_key' => env('NEXTLOAD_DIAGNOSTICS_KEY'),
    'pin_reveal_email' => env('NEXTLOAD_PIN_REVEAL_EMAIL'),
];
