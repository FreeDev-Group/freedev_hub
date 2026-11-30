<?php

return [
    // Application version shown in System health: APP_VERSION, else the REVISION file written by deploy/deploy.sh.
    'version' => env('APP_VERSION') ?: (is_file(base_path('REVISION')) ? trim((string) file_get_contents(base_path('REVISION'))) : null),

    // Status file written by deploy/backup.sh (shared storage); read by System health.
    'backup_status_path' => env('BACKUP_STATUS_PATH', storage_path('app/backup-status.json')),

    // A successful backup older than this is reported as a warning.
    'backup_max_age_hours' => (int) env('BACKUP_MAX_AGE_HOURS', 26),

    // Allow SMTP/integration connections to private networks (e.g. a local Mailpit).
    // Keep false in production to prevent SSRF.
    'allow_private_network' => (bool) env('SYSTEM_ALLOW_PRIVATE_NETWORK', env('APP_ENV') === 'local'),

    // Seconds a password confirmation stays valid for sensitive system changes.
    'reauth_timeout' => 900,

    // Scheduler heartbeat older than this is reported as failing.
    'heartbeat_stale_minutes' => 5,

    // Days of health check history kept.
    'health_history_days' => 7,
];
