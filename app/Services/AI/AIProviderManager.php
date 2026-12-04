<?php

namespace App\Services\AI;

use App\Services\AI\Contracts\AIProviderInterface;
use App\Services\AI\Providers\OllamaProvider;
use InvalidArgumentException;

/**
 * Resolves the active provider. Adding Groq, Gemini or OpenAI means adding a
 * class implementing AIProviderInterface, its config/ai.php entry and a line
 * in PROVIDERS; the chat, queue and usage layers do not change.
 */
class AIProviderManager
{
    /** @var array<string, string> name => label */
    private const PROVIDERS = [
        'ollama' => 'Ollama',
    ];

    /**
     * @return list<string>
     */
    public static function names(): array
    {
        return array_keys(self::PROVIDERS);
    }

    /**
     * @return array<string, string>
     */
    public static function labels(): array
    {
        return self::PROVIDERS;
    }

    public function provider(string $name): AIProviderInterface
    {
        return match ($name) {
            'ollama' => new OllamaProvider(config('ai.providers.ollama')),
            default => throw new InvalidArgumentException("Unknown AI provider [{$name}]."),
        };
    }
}
