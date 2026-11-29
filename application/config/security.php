<?php

return [

    /*
    |--------------------------------------------------------------------------
    | HTTPS & Transport Security
    |--------------------------------------------------------------------------
    |
    | Force HTTPS URL generation in production when APP_URL uses https://.
    | HSTS is strictly disabled in local and testing environments, and is only
    | emitted over secure production connections.
    |
    */

    'force_https' => filter_var(
        env('SECURITY_FORCE_HTTPS', env('APP_ENV') === 'production' && str_starts_with((string) env('APP_URL', ''), 'https://')),
        FILTER_VALIDATE_BOOLEAN
    ),

    'hsts' => [
        'enabled' => filter_var(
            env('SECURITY_HSTS_ENABLED', env('APP_ENV') === 'production' && str_starts_with((string) env('APP_URL', ''), 'https://')),
            FILTER_VALIDATE_BOOLEAN
        ),
        'max_age' => (int) env('SECURITY_HSTS_MAX_AGE', 31536000),
        'include_subdomains' => filter_var(env('SECURITY_HSTS_INCLUDE_SUBDOMAINS', false), FILTER_VALIDATE_BOOLEAN),
        'preload' => filter_var(env('SECURITY_HSTS_PRELOAD', false), FILTER_VALIDATE_BOOLEAN),
    ],

    /*
    |--------------------------------------------------------------------------
    | Content Security Policy (CSP)
    |--------------------------------------------------------------------------
    |
    | Tailored for the Laravel + Inertia + React + Tailwind + Vite production
    | build (no external CDNs or Google Fonts; system font stack only).
    |
    */

    'csp' => [
        'enabled' => filter_var(env('SECURITY_CSP_ENABLED', true), FILTER_VALIDATE_BOOLEAN),
        'report_only' => filter_var(env('SECURITY_CSP_REPORT_ONLY', false), FILTER_VALIDATE_BOOLEAN),
    ],

    'noindex' => filter_var(
        env('SECURITY_NOINDEX', env('APP_ENV') === 'staging'),
        FILTER_VALIDATE_BOOLEAN
    ),

];
