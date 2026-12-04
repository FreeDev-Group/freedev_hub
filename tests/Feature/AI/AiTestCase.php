<?php

namespace Tests\Feature\AI;

use App\Enums\AiMessageStatus;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

/**
 * FreeDev AI tests: the module is enabled and Ollama is replaced by HTTP fakes
 * (CI never needs a real model).
 */
abstract class AiTestCase extends TestCase
{
    use RefreshDatabase;

    protected const CHAT_URL = 'http://127.0.0.1:11434/api/chat';

    protected function setUp(): void
    {
        parent::setUp();

        config([
            'ai.enabled' => true,
            'ai.providers.ollama.base_url' => 'http://127.0.0.1:11434',
            'ai.flush_interval' => 0,
        ]);
    }

    /**
     * Newline-delimited JSON as streamed by Ollama's /api/chat.
     *
     * @param  list<string>  $deltas
     */
    protected function ndjson(array $deltas, string $doneReason = 'stop', int $promptTokens = 42, int $completionTokens = 7): string
    {
        $lines = array_map(fn ($delta) => json_encode(['model' => 'qwen3:1.7b', 'message' => ['role' => 'assistant', 'content' => $delta], 'done' => false]), $deltas);
        $lines[] = json_encode([
            'model' => 'qwen3:1.7b', 'message' => ['role' => 'assistant', 'content' => ''], 'done' => true, 'done_reason' => $doneReason,
            'total_duration' => 3_250_000_000, 'prompt_eval_count' => $promptTokens, 'eval_count' => $completionTokens,
        ]);

        return implode("\n", $lines)."\n";
    }

    /**
     * @param  list<string>  $deltas
     */
    protected function fakeOllama(array $deltas = ['Hello', ' world'], string $doneReason = 'stop'): void
    {
        Http::fake([self::CHAT_URL => Http::response($this->ndjson($deltas, $doneReason), 200, ['Content-Type' => 'application/x-ndjson'])]);
    }

    /**
     * A conversation with one question and a queued answer.
     */
    protected function queuedAnswer(?User $owner = null, string $question = 'What is a closure?', array $history = []): AiMessage
    {
        $conversation = AiConversation::factory()->create(['user_id' => ($owner ?? User::factory()->mentee()->create())->id]);

        foreach ([...$history, $question] as $content) {
            AiMessage::factory()->create(['ai_conversation_id' => $conversation->id, 'content' => $content]);
        }

        $answer = AiMessage::factory()->assistant(AiMessageStatus::Queued)->create(['ai_conversation_id' => $conversation->id, 'content' => '']);
        AiUsageLog::create([
            'user_id' => $conversation->user_id, 'ai_conversation_id' => $conversation->id, 'ai_message_id' => $answer->id,
            'provider' => 'ollama', 'model' => 'qwen3:1.7b', 'status' => AiMessageStatus::Queued,
        ]);

        return $answer;
    }
}
