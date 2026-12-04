<?php

namespace Tests\Feature\AI;

use App\Enums\AiMessageStatus;
use App\Jobs\GenerateAiResponse;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\User;
use App\Services\AI\AIChatService;
use App\Services\AI\AIProviderException;
use App\Services\AI\AISettings;
use App\Services\System\SystemSettings;
use GuzzleHttp\Psr7\Stream;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Queue\TimeoutExceededException;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;

class GenerationTest extends AiTestCase
{
    private function chat(): AIChatService
    {
        return app(AIChatService::class);
    }

    public function test_question_is_queued_on_the_dedicated_ai_queue(): void
    {
        Queue::fake();
        $user = User::factory()->mentee()->create();

        $answer = $this->chat()->ask($user, null, "  How do I write a for loop?  \r\n");

        $conversation = $answer->conversation;
        $this->assertSame($user->id, $conversation->user_id);
        $this->assertSame('How do I write a for loop?', $conversation->title);
        $this->assertSame(['user', 'assistant'], $conversation->messages->pluck('role')->all());
        $this->assertSame(AiMessageStatus::Queued, $answer->status);
        $this->assertSame(['ollama', 'qwen3:1.7b'], [$answer->provider, $answer->model]);
        $this->assertSame(1, AiUsageLog::where('ai_message_id', $answer->id)->where('status', 'queued')->count());

        Queue::assertPushedOn('ai', GenerateAiResponse::class, fn (GenerateAiResponse $job) => $job->messageId === $answer->id
            && $job->connection === 'ai'
            && $job->timeout === app(AISettings::class)->jobTimeout());
    }

    public function test_streamed_answer_is_persisted_with_usage(): void
    {
        $this->fakeOllama(['A closure ', 'captures ', 'variables.']);
        $answer = $this->queuedAnswer();

        $this->assertNull($this->chat()->generate($answer->id));

        $answer->refresh();
        $this->assertSame(AiMessageStatus::Completed, $answer->status);
        $this->assertSame('A closure captures variables.', $answer->content);
        $this->assertSame([42, 7, 3250, 'stop'], [$answer->prompt_tokens, $answer->completion_tokens, $answer->duration_ms, $answer->finish_reason]);
        $this->assertNotNull($answer->started_at);
        $this->assertNotNull($answer->completed_at);

        $log = AiUsageLog::sole();
        $this->assertSame([AiMessageStatus::Completed, 42, 7, 3250], [$log->status, $log->prompt_tokens, $log->completion_tokens, $log->duration_ms]);
    }

    public function test_partial_output_is_saved_while_streaming(): void
    {
        $answer = $this->queuedAnswer();
        $seen = [];

        // Each chunk is persisted before the next one is read (flush interval 0 in tests).
        Http::fake([self::CHAT_URL => function () use ($answer, &$seen) {
            return Http::response(new class($this->ndjson(['one ', 'two ', 'three']), $answer->id, $seen) extends Stream
            {
                public function __construct(string $body, private int $id, private array &$seen)
                {
                    $resource = fopen('php://temp', 'r+');
                    fwrite($resource, $body);
                    rewind($resource);
                    parent::__construct($resource);
                }

                public function read($length): string
                {
                    $this->seen[] = AiMessage::whereKey($this->id)->value('content');

                    return parent::read(64);
                }
            });
        }]);

        $this->chat()->generate($answer->id);

        $this->assertContains('one two ', $seen);
        $this->assertSame('one two three', $answer->fresh()->content);
    }

    public function test_context_contains_system_prompt_and_recent_history_only(): void
    {
        $this->fakeOllama();
        $user = User::factory()->mentee()->create(['locale' => 'fr']);
        $conversation = AiConversation::factory()->create(['user_id' => $user->id]);
        AiMessage::factory()->create(['ai_conversation_id' => $conversation->id, 'content' => 'First question']);
        AiMessage::factory()->assistant()->create(['ai_conversation_id' => $conversation->id, 'content' => '<think>hidden</think>First answer']);
        AiMessage::factory()->create(['ai_conversation_id' => $conversation->id, 'content' => 'Second question']);
        AiMessage::factory()->assistant(AiMessageStatus::Failed)->create(['ai_conversation_id' => $conversation->id, 'content' => 'broken']);
        AiMessage::factory()->create(['ai_conversation_id' => $conversation->id, 'content' => 'Third question with '.config('app.key')]);
        $answer = AiMessage::factory()->assistant(AiMessageStatus::Queued)->create(['ai_conversation_id' => $conversation->id, 'content' => '']);

        $this->chat()->generate($answer->id);

        Http::assertSent(function (Request $request) {
            $messages = $request['messages'];

            return $messages[0]['role'] === 'system'
                && str_contains($messages[0]['content'], 'FreeDev AI')
                && str_contains($messages[0]['content'], 'Answer in French')
                && array_column(array_slice($messages, 1), 'content') === ['First question', 'First answer', 'Second question', 'Third question with [redacted]'];
        });
    }

    public function test_history_is_bounded_by_the_context_length(): void
    {
        $this->fakeOllama();
        app(SystemSettings::class)->update('ai', ['ai.context_length' => 512, 'ai.max_output' => 256], null);
        $answer = $this->queuedAnswer(question: 'Latest question', history: [str_repeat('old ', 2000)]);

        $this->chat()->generate($answer->id);

        Http::assertSent(fn (Request $request) => count($request['messages']) === 2
            && $request['messages'][1]['content'] === 'Latest question'
            && $request['options']['num_ctx'] === 512);
    }

    public function test_cancel_a_queued_answer_immediately(): void
    {
        Http::fake();
        $answer = $this->queuedAnswer();

        $this->chat()->cancel($answer->conversation->user, $answer);
        $this->chat()->generate($answer->id);

        $this->assertSame(AiMessageStatus::Cancelled, $answer->fresh()->status);
        $this->assertSame(AiMessageStatus::Cancelled, AiUsageLog::sole()->status);
        Http::assertNothingSent();
    }

    public function test_cancel_a_running_generation_keeps_the_partial_answer(): void
    {
        $answer = $this->queuedAnswer();
        $user = $answer->conversation->user;

        Http::fake([self::CHAT_URL => function () use ($answer, $user) {
            // The user presses Stop while the model is answering.
            AiMessage::whereKey($answer->id)->update(['status' => 'generating']);
            $this->chat()->cancel($user, $answer->fresh());
            AiMessage::whereKey($answer->id)->update(['status' => 'generating']);

            return Http::response($this->ndjson(['Partial', ' answer', ' never sent']));
        }]);

        $this->chat()->generate($answer->id);

        $answer->refresh();
        $this->assertSame(AiMessageStatus::Cancelled, $answer->status);
        $this->assertSame('Partial', $answer->content);
        $this->assertNotNull($answer->cancel_requested_at);
    }

    public function test_provider_failure_marks_the_answer_failed_without_details(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 7: Failed to connect to 127.0.0.1 port 11434'));
        $answer = $this->queuedAnswer();

        $this->chat()->generate($answer->id);

        $answer->refresh();
        $this->assertSame([AiMessageStatus::Failed, 'unavailable'], [$answer->status, $answer->error_code]);
        $this->assertSame(['failed', 'unavailable'], [AiUsageLog::sole()->status->value, AiUsageLog::sole()->error_code]);

        $this->actingAs($answer->conversation->user)->get(route('ai.index', $answer->ai_conversation_id))
            ->assertOk()
            ->assertSee(AIProviderException::describe('unavailable'))
            ->assertDontSee('11434')
            ->assertDontSee('127.0.0.1');
    }

    public function test_generation_timeout_and_job_timeout_fail_the_answer(): void
    {
        Http::fake(fn () => throw new ConnectionException('cURL error 28: Operation timed out'));
        $answer = $this->queuedAnswer();
        $this->chat()->generate($answer->id);
        $this->assertSame([AiMessageStatus::Failed, 'timeout'], [$answer->fresh()->status, $answer->fresh()->error_code]);

        // The worker killed the job (job timeout): failed() records it.
        $stuck = $this->queuedAnswer();
        AiMessage::whereKey($stuck->id)->update(['status' => 'generating', 'started_at' => now()]);
        (new GenerateAiResponse($stuck->id, 360))->failed(new TimeoutExceededException('timed out'));
        $this->assertSame([AiMessageStatus::Failed, 'timeout'], [$stuck->fresh()->status, $stuck->fresh()->error_code]);
    }

    public function test_queue_retry_after_exceeds_the_longest_job_timeout(): void
    {
        $maxJobTimeout = (int) config('ai.max_timeout') + 60;

        $this->assertSame('ai', config('ai.queue.connection'));
        $this->assertSame('database', config('queue.connections.ai.driver'));
        $this->assertGreaterThan($maxJobTimeout, config('queue.connections.ai.retry_after'));
        $this->assertSame('ai', config('queue.connections.ai.queue'));
        // The e-mail/notification worker processes the default queue of the default connection only.
        $this->assertNotSame(config('queue.connections.ai.queue'), config('queue.connections.database.queue'));

        app(SystemSettings::class)->update('ai', ['ai.timeout' => 9999], null);
        $this->assertSame($maxJobTimeout, app(AISettings::class)->jobTimeout());
    }

    public function test_only_one_generation_runs_at_a_time(): void
    {
        $this->fakeOllama();
        $answer = $this->queuedAnswer();
        $slot = Cache::lock('ai:generation-slot:0', 60);
        $this->assertTrue($slot->get());

        $this->assertSame(5, $this->chat()->generate($answer->id), 'The job is released while the slot is busy.');
        $this->assertSame(AiMessageStatus::Queued, $answer->fresh()->status);
        Http::assertNothingSent();

        // A second slot allows a second simultaneous generation.
        app(SystemSettings::class)->update('ai', ['ai.max_concurrent' => 2], null);
        $this->assertNull($this->chat()->generate($answer->id));
        $this->assertSame(AiMessageStatus::Completed, $answer->fresh()->status);

        $slot->release();
    }

    public function test_job_releases_itself_while_waiting_for_a_slot(): void
    {
        $answer = $this->queuedAnswer();
        Cache::lock('ai:generation-slot:0', 60)->get();

        $job = (new GenerateAiResponse($answer->id, 360))->withFakeQueueInteractions();
        $job->handle($this->chat());

        $job->assertReleased(delay: 5);
    }

    public function test_an_answer_is_never_generated_twice(): void
    {
        $this->fakeOllama();
        $answer = $this->queuedAnswer();

        $this->chat()->generate($answer->id);
        $this->chat()->generate($answer->id); // duplicate delivery

        Http::assertSentCount(1);
        $this->assertSame(1, AiMessage::where('role', 'assistant')->count());
    }

    public function test_answers_waiting_too_long_fail_as_busy(): void
    {
        Http::fake();
        $answer = $this->queuedAnswer();
        AiMessage::whereKey($answer->id)->update(['updated_at' => now()->subSeconds(config('ai.queue.max_wait') + 1)]);

        $this->chat()->generate($answer->id);

        $this->assertSame([AiMessageStatus::Failed, 'busy'], [$answer->fresh()->status, $answer->fresh()->error_code]);
        Http::assertNothingSent();
    }

    public function test_stale_generations_are_recovered_by_maintenance(): void
    {
        $stuck = $this->queuedAnswer();
        AiMessage::whereKey($stuck->id)->update(['status' => 'generating', 'started_at' => now()->subHours(2)]);
        $running = $this->queuedAnswer();
        AiMessage::whereKey($running->id)->update(['status' => 'generating', 'started_at' => now()]);

        $this->artisan('ai:maintenance')->assertSuccessful();

        $this->assertSame(AiMessageStatus::Failed, $stuck->fresh()->status);
        $this->assertSame(AiMessageStatus::Generating, $running->fresh()->status);
    }

    public function test_retention_deletes_inactive_conversations_but_keeps_usage(): void
    {
        $old = $this->queuedAnswer();
        AiMessage::whereKey($old->id)->update(['status' => 'completed']);
        AiConversation::whereKey($old->ai_conversation_id)->update(['last_message_at' => now()->subDays(91)]);
        $recent = AiConversation::factory()->create();
        $oldConversation = AiConversation::find($old->ai_conversation_id);

        $this->artisan('ai:maintenance')->assertSuccessful();

        $this->assertModelMissing($oldConversation);
        $this->assertSame(0, AiMessage::where('ai_conversation_id', $old->ai_conversation_id)->count());
        $this->assertModelExists($recent);
        $this->assertNull(AiUsageLog::sole()->ai_conversation_id);

        // 0 keeps conversations.
        app(SystemSettings::class)->update('ai', ['ai.retention_days' => 0], null);
        AiConversation::whereKey($recent->id)->update(['last_message_at' => now()->subYears(3)]);
        $this->artisan('ai:maintenance')->assertSuccessful();
        $this->assertModelExists($recent);
    }

    public function test_disabled_module_fails_queued_answers(): void
    {
        Http::fake();
        $answer = $this->queuedAnswer();
        config(['ai.enabled' => false]);

        $this->chat()->generate($answer->id);

        $this->assertSame([AiMessageStatus::Failed, 'disabled'], [$answer->fresh()->status, $answer->fresh()->error_code]);
        Http::assertNothingSent();
    }
}
