<?php

return [
    // Application version shown in System health (set APP_VERSION on deploy).
    'version' => env('APP_VERSION'),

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
