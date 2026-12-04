<?php

namespace App\Services\AI;

use App\Enums\Feature;
use App\Services\System\Features;
use App\Services\System\SystemSettings;

/**
 * Effective FreeDev AI configuration: System → Artificial Intelligence values
 * over config/ai.php defaults. The provider endpoint is never a setting.
 */
class AISettings
{
    public function __construct(private readonly SystemSettings $settings, private readonly Features $features) {}

    public function enabled(): bool
    {
        return $this->features->enabled(Feature::AiAssistant);
    }

    public function provider(): string
    {
        $provider = (string) $this->settings->get('ai.provider');

        return in_array($provider, AIProviderManager::names(), true) ? $provider : 'ollama';
    }

    /**
     * Models users may choose from.
     *
     * @return list<string>
     */
    public function models(): array
    {
        $models = array_values(array_unique(array_filter(array_map('trim', explode(',', (string) $this->settings->get('ai.models'))))));

        return $models !== [] ? $models : [$this->defaultModel()];
    }

    public function defaultModel(): string
    {
        return (string) ($this->settings->get('ai.default_model') ?: config('ai.model'));
    }

    /**
     * The requested model when it is offered, the default model otherwise.
     */
    public function resolveModel(?string $model): string
    {
        return $model !== null && in_array($model, $this->models(), true) ? $model : $this->defaultModel();
    }

    public function timeout(): int
    {
        return $this->clamp('ai.timeout', 30, (int) config('ai.max_timeout'));
    }

    public function contextLength(): int
    {
        return $this->clamp('ai.context_length', 512, 32768);
    }

    public function maxTokens(): int
    {
        return min($this->clamp('ai.max_output', 32, 4096), $this->contextLength() - 1);
    }

    /** Requests per user per day; 0 means unlimited. */
    public function dailyUserLimit(): int
    {
        return $this->clamp('ai.daily_user_limit', 0, 1000);
    }

    public function maxConcurrent(): int
    {
        return $this->clamp('ai.max_concurrent', 1, 8);
    }

    /** Days of inactivity before a conversation is deleted; 0 keeps conversations. */
    public function retentionDays(): int
    {
        return $this->clamp('ai.retention_days', 0, 3650);
    }

    /** The custom system prompt, or null for the built-in one. */
    public function customSystemPrompt(): ?string
    {
        $prompt = trim((string) $this->settings->get('ai.system_prompt'));

        return $prompt !== '' ? $prompt : null;
    }

    /**
     * Seconds the queue worker lets a generation job run: the request timeout
     * plus room for context building and persistence. Always below the AI
     * queue's retry_after (config/queue.php), so a job is never run twice.
     */
    public function jobTimeout(): int
    {
        return $this->timeout() + 60;
    }

    private function clamp(string $key, int $min, int $max): int
    {
        return max($min, min($max, (int) $this->settings->get($key)));
    }
}
