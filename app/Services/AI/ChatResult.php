<?php

namespace App\Services\AI;

/**
 * Outcome of a streamed completion.
 */
final readonly class ChatResult
{
    public function __construct(
        public string $content,
        public bool $cancelled = false,
        public ?string $finishReason = null,
        public ?int $promptTokens = null,
        public ?int $completionTokens = null,
        public ?int $durationMs = null,
    ) {}
}
