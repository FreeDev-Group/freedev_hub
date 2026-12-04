<?php

namespace App\Services\AI\Contracts;

use App\Services\AI\AIProviderException;
use App\Services\AI\ChatRequest;
use App\Services\AI\ChatResult;

/**
 * A language model backend (Ollama today; Groq, Gemini or OpenAI later).
 *
 * Implementations only talk to their own server-controlled endpoint, never
 * perform application actions, and raise AIProviderException with a stable
 * error code: messages must not leak infrastructure details to users.
 */
interface AIProviderInterface
{
    /** Stable identifier stored with messages and usage logs. */
    public function name(): string;

    /**
     * Streams a chat completion. $onDelta receives each text fragment and
     * returns false to stop the generation (cancellation).
     *
     * @param  callable(string): bool  $onDelta
     *
     * @throws AIProviderException
     */
    public function stream(ChatRequest $request, callable $onDelta): ChatResult;

    /**
     * Models installed on the provider.
     *
     * @return list<string>
     *
     * @throws AIProviderException
     */
    public function models(): array;

    /**
     * Connection check for System Administration.
     *
     * @return array{ok: bool, version: ?string, models: list<string>, error: ?string}
     */
    public function check(): array;
}
