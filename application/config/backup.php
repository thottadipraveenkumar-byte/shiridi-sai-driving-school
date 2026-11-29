<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Backup Storage Location
    |--------------------------------------------------------------------------
    |
    | Stored outside public_html / public/ so backup archives are never
    | web-accessible.
    |
    */

    'storage_path' => env('BACKUP_STORAGE_PATH', storage_path('app/backups')),

    /*
    |--------------------------------------------------------------------------
    | Backup Encryption (Optional AES-256-GCM)
    |--------------------------------------------------------------------------
    |
    | Set a dedicated random 32+ character key (or base64:... key) in .env
    | as BACKUP_ENCRYPTION_KEY to encrypt backup archives at rest.
    | Never reuse APP_KEY unless explicitly intended.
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
