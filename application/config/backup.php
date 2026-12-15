<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backup Storage Location
    |--------------------------------------------------------------------------
    |
    | Must resolve outside public_html / public/ so backup archives are never
    | web-accessible. The .htaccess file written inside the backup directory is
    | defense-in-depth only, not primary protection.
    |
    */

    'storage_path' => env('BACKUP_STORAGE_PATH', storage_path('app/backups')),

    /*
    |--------------------------------------------------------------------------
    | Backup Encryption (SSSBK2 XChaCha20-Poly1305)
    |--------------------------------------------------------------------------
    |
    | Set a dedicated key of at least 32 cryptographically random bytes in .env
    | as BACKUP_ENCRYPTION_KEY (prefer base64:... from random_bytes(32)).
    | Reusing APP_KEY as BACKUP_ENCRYPTION_KEY is strictly rejected.
    |
    */

    'encryption_key' => env('BACKUP_ENCRYPTION_KEY'),

    'require_encryption_in_production' => filter_var(
        env('BACKUP_REQUIRE_ENCRYPTION_IN_PRODUCTION', true),
        FILTER_VALIDATE_BOOLEAN
    ),

    /*
    |--------------------------------------------------------------------------
    | Database Dump Tooling
    |--------------------------------------------------------------------------
    |
    | If mysqldump is unavailable on shared hosting, BackupService falls back
    | to a pure-PHP PDO logical SQL dumper automatically.
    |
    */

    'mysqldump_path' => env('BACKUP_MYSQLDUMP_PATH'),

    /*
    |--------------------------------------------------------------------------
    | Included Persistent Application Directories
    |--------------------------------------------------------------------------
    |
    | Relative to base_path(). Excludes vendor/, node_modules/, caches, logs,
    | and .env secrets.
    |
    */

    'include_paths' => [
        'storage/app/private',
        'storage/app/public',
    ],

    /*
    |--------------------------------------------------------------------------
    | Retention Policy (Grandfather-Father-Son)
    |--------------------------------------------------------------------------
    */

    'retention' => [
        'daily_days' => (int) env('BACKUP_RETENTION_DAILY', 14),
        'weekly_weeks' => (int) env('BACKUP_RETENTION_WEEKLY', 8),
        'monthly_months' => (int) env('BACKUP_RETENTION_MONTHLY', 12),
    ],

];
