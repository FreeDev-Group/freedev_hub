<?php

/*
 * Phase 14 — communication and collaboration. Defaults below; attachment limits, retention and
 * the edit window can be changed at runtime by super administrators (System → Communication).
 */
return [
    'messages' => [
        'max_length' => (int) env('MESSAGE_MAX_LENGTH', 5000),
        // Minutes during which authors may edit their messages (0 = no limit). Deletion is always allowed.
        'edit_window_minutes' => (int) env('MESSAGE_EDIT_WINDOW_MINUTES', 0),
        // Days messages are kept (0 = kept until deleted). Applied daily by communication:maintenance.
        'retention_days' => (int) env('MESSAGE_RETENTION_DAYS', 0),
        'page_size' => 40,
    ],

    'attachments' => [
        'max_kb' => (int) env('MESSAGE_ATTACHMENT_MAX_KB', 10240),
        'max_files' => (int) env('MESSAGE_ATTACHMENT_MAX_FILES', 5),
        'mimes' => 'pdf,png,jpg,jpeg,gif,webp,txt,md,csv,zip,docx,xlsx,pptx',
    ],

    'rate_limits' => [
        'messages_per_minute' => (int) env('MESSAGE_RATE_PER_MINUTE', 20),
        'conversations_per_hour' => (int) env('MESSAGE_NEW_CONVERSATIONS_PER_HOUR', 20),
        'reports_per_hour' => 10,
        // An identical message from the same author in the same conversation within this window is refused.
        'duplicate_seconds' => 15,
    ],

    // Polling (no broadcasting server). Seconds; Livewire polls only while the tab is visible.
    'realtime' => [
        'thread_poll_seconds' => (int) env('MESSAGE_POLL_SECONDS', 4),
        'sidebar_poll_seconds' => 15,
        'typing_ttl_seconds' => 6,
        'presence_ttl_seconds' => 90,
    ],

    'notifications' => [
        // Daily digest of unread conversations for users who enabled it (e-mail).
        'digest_time' => env('MESSAGE_DIGEST_TIME', '18:00'),
    ],
];
