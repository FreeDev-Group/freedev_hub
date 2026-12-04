<?php

/*
| FreeDev AI assistant (docs/AI.md).
|
| These values are the defaults. Super administrators override the runtime
| settings (models, limits, system prompt...) in System → Artificial
| Intelligence; the provider endpoint is server-controlled and only set here.
*/

return [
    // Default module state until a super administrator enables or disables it (Feature management).
    'enabled' => (bool) env('AI_ENABLED', false),

    'provider' => env('AI_PROVIDER', 'ollama'),

    'providers' => [
        'ollama' => [
            // Server-controlled endpoint: never editable from the web interface.
            'base_url' => env('AI_BASE_URL', 'http://127.0.0.1:11434'),
            // Strict allowlist checked before every request (SSRF protection).
            'allowed_hosts' => array_values(array_filter(array_map('trim', explode(',', (string) env('AI_ALLOWED_HOSTS', '127.0.0.1,localhost,::1'))))),
            // How long Ollama keeps the model in memory after a request.
            'keep_alive' => env('AI_KEEP_ALIVE', '10m'),
            // Thinking mode (qwen3): disabled by default, it multiplies generation time on CPU.
            'think' => (bool) env('AI_THINK', false),
            'connect_timeout' => 5,
        ],
    ],

    'model' => env('AI_MODEL', 'qwen3:1.7b'),

    // Models offered to users (comma-separated); must be installed in Ollama.
    'models' => env('AI_MODELS', env('AI_MODEL', 'qwen3:1.7b')),

    // Seconds a single generation may take (request timeout).
    'timeout' => (int) env('AI_TIMEOUT', 300),

    // Upper bound accepted for the timeout setting; the queue retry_after must exceed it (see 'queue').
    'max_timeout' => 600,

    // Model context window (tokens) and maximum output tokens.
    'context_length' => (int) env('AI_CONTEXT_LENGTH', 2048),
    'max_tokens' => (int) env('AI_MAX_TOKENS', 256),

    // Simultaneous generations across the whole platform.
    'max_concurrent' => (int) env('AI_MAX_CONCURRENT_REQUESTS', 1),

    // Requests per user per day (0 = unlimited).
    'daily_user_limit' => (int) env('AI_DAILY_USER_LIMIT', 20),

    // Conversations without activity for this many days are deleted (0 = keep).
    'retention_days' => (int) env('AI_RETENTION_DAYS', 90),

    // Usage statistics (no message content) are kept this many days.
    'usage_retention_days' => (int) env('AI_USAGE_RETENTION_DAYS', 365),

    'limits' => [
        // Characters per user message.
        'prompt_characters' => 4000,
        // Previous messages sent as context (newest first, also bounded by the context length).
        'history_messages' => 10,
        // Requests per user per minute.
        'per_minute' => (int) env('AI_RATE_PER_MINUTE', 6),
    ],

    'queue' => [
        // Dedicated connection and queue: never processed by the e-mail/notification worker.
        'connection' => env('AI_QUEUE_CONNECTION', 'ai'),
        'name' => env('AI_QUEUE', 'ai'),
        // A request still queued after this many seconds fails as "busy".
        'max_wait' => (int) env('AI_QUEUE_MAX_WAIT', 1800),
    ],

    // Seconds between persisted chunks of a streamed answer (and cancellation checks).
    'flush_interval' => 0.5,
];
