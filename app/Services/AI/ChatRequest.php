<?php

namespace App\Services\AI;

/**
 * Provider-neutral chat completion request.
 */
final readonly class ChatRequest
{
    /**
     * @param  list<array{role: string, content: string}>  $messages  system, user and assistant messages, oldest first
     */
    public function __construct(
        public string $model,
        public array $messages,
        public int $maxTokens,
        public int $contextLength,
        public int $timeout,
    ) {}
}
