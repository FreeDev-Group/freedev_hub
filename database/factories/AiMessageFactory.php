<?php

namespace Database\Factories;

use App\Enums\AiMessageStatus;
use App\Models\AiConversation;
use App\Models\AiMessage;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<AiMessage>
 */
class AiMessageFactory extends Factory
{
    public function definition(): array
    {
        return [
            'ai_conversation_id' => AiConversation::factory(),
            'role' => AiMessage::ROLE_USER,
            'content' => fake()->sentence(),
            'status' => AiMessageStatus::Completed,
        ];
    }

    public function assistant(AiMessageStatus $status = AiMessageStatus::Completed): static
    {
        return $this->state(fn () => ['role' => AiMessage::ROLE_ASSISTANT, 'status' => $status, 'provider' => 'ollama', 'model' => 'qwen3:1.7b']);
    }
}
