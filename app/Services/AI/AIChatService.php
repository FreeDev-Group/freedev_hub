<?php

namespace App\Services\AI;

use App\Enums\AiMessageStatus;
use App\Jobs\GenerateAiResponse;
use App\Models\AiConversation;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\User;
use Illuminate\Contracts\Cache\Lock;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * FreeDev AI conversations.
 *
 * Requests are accepted here (authorization, validation, rate limit, daily
 * quota, one pending answer per user) and answered by GenerateAiResponse on
 * the dedicated AI queue: generate() streams the provider's answer into the
 * message row, which the chat page polls. A global pool of cache-lock slots
 * bounds simultaneous generations (AISettings::maxConcurrent()).
 */
class AIChatService
{
    /** Approximate characters per token, used to fit the history in the context window. */
    private const CHARS_PER_TOKEN = 4;

    public function __construct(
        private readonly AISettings $settings,
        private readonly AIUsageService $usage,
        private readonly AIProviderManager $providers,
        private readonly AIPrompt $prompt,
    ) {}

    /**
     * Stores the question and queues the answer.
     *
     * @return AiMessage the queued assistant message
     *
     * @throws ValidationException
     */
    public function ask(User $user, ?AiConversation $conversation, string $prompt, ?string $model = null): AiMessage
    {
        $this->ensureAvailable();
        Gate::forUser($user)->authorize($conversation ? 'update' : 'create', $conversation ?? AiConversation::class);

        $prompt = trim(str_replace("\r\n", "\n", $prompt));
        $max = (int) config('ai.limits.prompt_characters');

        if ($prompt === '') {
            throw ValidationException::withMessages(['prompt' => __('Write a message first.')]);
        }

        if (mb_strlen($prompt) > $max) {
            throw ValidationException::withMessages(['prompt' => __('Messages are limited to :max characters.', ['max' => $max])]);
        }

        return $this->forUser($user, function () use ($user, $conversation, $prompt, $model) {
            $this->ensureAllowance($user);

            $message = DB::transaction(function () use ($user, $conversation, $prompt, $model) {
                $model = $this->settings->resolveModel($model);
                $conversation ??= AiConversation::create([
                    'user_id' => $user->id,
                    'title' => Str::limit(trim((string) preg_replace('/\s+/', ' ', $prompt)), 60, '…'),
                ]);

                $conversation->messages()->create(['role' => AiMessage::ROLE_USER, 'content' => $prompt, 'status' => AiMessageStatus::Completed]);
                $assistant = $conversation->messages()->create([
                    'role' => AiMessage::ROLE_ASSISTANT,
                    'content' => '',
                    'status' => AiMessageStatus::Queued,
                    'provider' => $this->settings->provider(),
                    'model' => $model,
                ]);
                $conversation->update(['model' => $model, 'last_message_at' => now()]);
                $this->usage->start($assistant, $user);

                return $assistant;
            });

            $this->dispatch($message);

            return $message;
        });
    }

    /**
     * Queues a failed or stopped answer again (latest message of the conversation only).
     *
     * @throws ValidationException
     */
    public function retry(User $user, AiMessage $message): AiMessage
    {
        $this->ensureAvailable();
        Gate::forUser($user)->authorize('update', $message->conversation);

        $isLatest = ! AiMessage::where('ai_conversation_id', $message->ai_conversation_id)->where('id', '>', $message->id)->exists();

        if (! $message->isAssistant() || ! $message->status->canRetry() || ! $isLatest) {
            throw ValidationException::withMessages(['prompt' => __('Only the last answer can be retried.')]);
        }

        return $this->forUser($user, function () use ($user, $message) {
            $this->ensureAllowance($user);

            $model = $this->settings->resolveModel($message->model);

            // Conditional transition: a double click or a concurrent retry queues the answer only once.
            $claimed = AiMessage::whereKey($message->id)
                ->whereIn('status', [AiMessageStatus::Failed->value, AiMessageStatus::Cancelled->value])
                ->update([
                    'status' => AiMessageStatus::Queued->value, 'content' => '', 'error_code' => null, 'finish_reason' => null,
                    'provider' => $this->settings->provider(), 'model' => $model, 'prompt_tokens' => null, 'completion_tokens' => null,
                    'duration_ms' => null, 'cancel_requested_at' => null, 'started_at' => null, 'completed_at' => null, 'updated_at' => now(),
                ]);

            $message->refresh();

            if ($claimed === 1) {
                $message->conversation->update(['last_message_at' => now()]);
                $this->usage->start($message, $user);
                $this->dispatch($message);
            }

            return $message;
        });
    }

    /**
     * Stops an answer: a queued one is cancelled at once, a running one at its next chunk.
     */
    public function cancel(User $user, AiMessage $message): void
    {
        Gate::forUser($user)->authorize('update', $message->conversation);

        $cancelled = AiMessage::whereKey($message->id)->where('status', AiMessageStatus::Queued->value)
            ->update(['status' => AiMessageStatus::Cancelled->value, 'completed_at' => now(), 'updated_at' => now()]);

        if ($cancelled === 1) {
            $this->usage->record($message->refresh());

            return;
        }

        AiMessage::whereKey($message->id)->where('status', AiMessageStatus::Generating->value)
            ->update(['cancel_requested_at' => now()]);
    }

    public function rename(User $user, AiConversation $conversation, string $title): void
    {
        Gate::forUser($user)->authorize('update', $conversation);

        $title = trim((string) preg_replace('/\s+/', ' ', $title));

        if ($title === '' || mb_strlen($title) > 120) {
            throw ValidationException::withMessages(['title' => __('The title must contain 1 to 120 characters.')]);
        }

        $conversation->update(['title' => $title]);
    }

    /**
     * Deletes a conversation and its messages. A running generation stops at its next chunk.
     */
    public function delete(User $user, AiConversation $conversation): void
    {
        Gate::forUser($user)->authorize('delete', $conversation);

        $conversation->delete();
    }

    /**
     * Deletes every conversation of the user. Usage statistics (no content) are kept.
     */
    public function deleteAll(User $user): int
    {
        return AiConversation::ownedBy($user)->delete();
    }

    /**
     * Runs a queued answer (GenerateAiResponse). Returns a delay in seconds when
     * every generation slot is busy and the job must be released, null otherwise.
     */
    public function generate(int $messageId): ?int
    {
        $message = AiMessage::with('conversation.user')->find($messageId);

        if ($message === null || $message->status !== AiMessageStatus::Queued) {
            return null; // Deleted, cancelled or already handled (duplicate delivery).
        }

        if (! $this->settings->enabled()) {
            $this->fail($message, 'disabled');

            return null;
        }

        if ($message->updated_at->lt(now()->subSeconds((int) config('ai.queue.max_wait')))) {
            $this->fail($message, 'busy');

            return null;
        }

        $slot = $this->acquireSlot();

        if ($slot === null) {
            return 5;
        }

        try {
            $claimed = AiMessage::whereKey($message->id)->where('status', AiMessageStatus::Queued->value)
                ->update(['status' => AiMessageStatus::Generating->value, 'started_at' => now(), 'updated_at' => now()]);

            if ($claimed === 1) {
                $this->usage->record($message->refresh());
                $this->stream($message);
            }
        } finally {
            $slot->release();
        }

        return null;
    }

    /**
     * Marks a pending answer as failed (provider error, job timeout, stale recovery).
     */
    public function fail(AiMessage $message, string $code, ?string $partial = null): void
    {
        $updated = AiMessage::whereKey($message->id)->whereIn('status', [AiMessageStatus::Queued->value, AiMessageStatus::Generating->value])
            ->update(array_filter([
                'status' => AiMessageStatus::Failed->value,
                'error_code' => $code,
                'content' => $partial,
                'completed_at' => now(),
                'updated_at' => now(),
            ], fn ($value) => $value !== null));

        if ($updated === 1) {
            $this->usage->record($message->refresh());
        }
    }

    /**
     * Fails answers left pending by a crashed worker. Returns the number recovered.
     */
    public function recoverStale(): int
    {
        $count = 0;

        AiMessage::where('status', AiMessageStatus::Generating->value)
            ->where('started_at', '<', now()->subSeconds($this->settings->jobTimeout() + 120))
            ->each(function (AiMessage $message) use (&$count) {
                $this->fail($message, AIProviderException::TIMEOUT);
                $count++;
            });

        AiMessage::where('status', AiMessageStatus::Queued->value)
            ->where('updated_at', '<', now()->subSeconds((int) config('ai.queue.max_wait') + 300))
            ->each(function (AiMessage $message) use (&$count) {
                $this->fail($message, 'busy');
                $count++;
            });

        return $count;
    }

    /**
     * Retention: deletes inactive conversations and old usage statistics.
     *
     * @return array{conversations: int, usage_logs: int}
     */
    public function prune(): array
    {
        $conversations = 0;

        if (($days = $this->settings->retentionDays()) > 0) {
            $conversations = AiConversation::where('last_message_at', '<', now()->subDays($days))
                ->whereDoesntHave('messages', fn ($q) => $q->whereIn('status', AiMessageStatus::pending()))
                ->delete();
        }

        $usage = AiUsageLog::where('created_at', '<', now()->subDays(max(30, (int) config('ai.usage_retention_days'))))->delete();

        return ['conversations' => $conversations, 'usage_logs' => $usage];
    }

    /**
     * Answers waiting before this one (queued earlier or being generated).
     */
    public function queuePosition(AiMessage $message): int
    {
        return AiMessage::where(fn ($q) => $q->where('status', AiMessageStatus::Generating->value)
            ->orWhere(fn ($q) => $q->where('status', AiMessageStatus::Queued->value)->where('id', '<', $message->id)))
            ->count();
    }

    /**
     * Messages sent to the model: system prompt, then the most recent history
     * that fits the context window next to the reserved output tokens.
     *
     * @return list<array{role: string, content: string}>
     */
    public function context(AiMessage $message, User $user): array
    {
        $system = $this->redact($this->prompt->for($user));
        $budget = ($this->settings->contextLength() - $this->settings->maxTokens()) * self::CHARS_PER_TOKEN - mb_strlen($system);

        $history = AiMessage::where('ai_conversation_id', $message->ai_conversation_id)
            ->where('id', '<', $message->id)
            ->where(fn ($q) => $q->where('role', AiMessage::ROLE_USER)
                ->orWhere(fn ($q) => $q->where('role', AiMessage::ROLE_ASSISTANT)->where('status', AiMessageStatus::Completed->value)))
            ->orderByDesc('id')
            ->limit(max(1, (int) config('ai.limits.history_messages')))
            ->get(['id', 'role', 'content']);

        $selected = [];

        foreach ($history as $index => $item) {
            $content = $this->redact($item->visibleContent());

            if ($index === 0) {
                // The question being answered is always sent, shortened if it alone exceeds the budget.
                $content = mb_substr($content, -max(200, $budget));
            } elseif (mb_strlen($content) > $budget) {
                break;
            }

            $budget -= mb_strlen($content);
            array_unshift($selected, ['role' => $item->role, 'content' => $content]);
        }

        // The conversation sent to the model starts with a question.
        while ($selected !== [] && $selected[0]['role'] !== AiMessage::ROLE_USER) {
            array_shift($selected);
        }

        return [['role' => 'system', 'content' => $system], ...$selected];
    }

    private function stream(AiMessage $message): void
    {
        $content = '';
        $lastFlush = microtime(true);
        $interval = (float) config('ai.flush_interval');

        $request = new ChatRequest(
            model: (string) $message->model,
            messages: $this->context($message, $message->conversation->user),
            maxTokens: $this->settings->maxTokens(),
            contextLength: $this->settings->contextLength(),
            timeout: $this->settings->timeout(),
        );

        try {
            $provider = $this->providers->provider($message->provider ?: $this->settings->provider());

            $result = $provider->stream($request, function (string $delta) use ($message, &$content, &$lastFlush, $interval): bool {
                $content .= $delta;

                if (microtime(true) - $lastFlush < $interval) {
                    return true;
                }

                $lastFlush = microtime(true);

                // Persists the partial answer; 0 rows means it was stopped or deleted meanwhile.
                return AiMessage::whereKey($message->id)
                    ->where('status', AiMessageStatus::Generating->value)
                    ->whereNull('cancel_requested_at')
                    ->update(['content' => $content, 'updated_at' => now()]) === 1;
            });

            $stopped = $result->cancelled || AiMessage::whereKey($message->id)->whereNotNull('cancel_requested_at')->exists();

            $finished = AiMessage::whereKey($message->id)->where('status', AiMessageStatus::Generating->value)->update([
                'status' => ($stopped ? AiMessageStatus::Cancelled : AiMessageStatus::Completed)->value,
                'content' => $result->content,
                'finish_reason' => $result->finishReason,
                'prompt_tokens' => $result->promptTokens,
                'completion_tokens' => $result->completionTokens,
                'duration_ms' => $result->durationMs,
                'completed_at' => now(),
                'updated_at' => now(),
            ]);

            if ($finished === 1) {
                AiConversation::whereKey($message->ai_conversation_id)->update(['last_message_at' => now()]);
                $this->usage->record($message->refresh());
            }
        } catch (AIProviderException $e) {
            Log::warning('FreeDev AI generation failed', ['message' => $message->id, 'code' => $e->errorCode, 'error' => $e->getMessage()]);
            $this->fail($message, $e->errorCode, $content !== '' ? $content : null);
        } catch (Throwable $e) {
            report($e);
            $this->fail($message, 'error', $content !== '' ? $content : null);
        }
    }

    private function dispatch(AiMessage $message): void
    {
        GenerateAiResponse::dispatch($message->id, $this->settings->jobTimeout());
    }

    private function acquireSlot(): ?Lock
    {
        $ttl = $this->settings->jobTimeout() + 30;

        for ($slot = 0; $slot < $this->settings->maxConcurrent(); $slot++) {
            $lock = Cache::lock("ai:generation-slot:{$slot}", $ttl);

            if ($lock->get()) {
                return $lock;
            }
        }

        return null;
    }

    /**
     * Serializes a user's requests (double submit, several tabs).
     *
     * @template T
     *
     * @param  callable(): T  $callback
     * @return T
     */
    private function forUser(User $user, callable $callback): mixed
    {
        $lock = Cache::lock("ai:user:{$user->id}", 10);

        if (! $lock->get()) {
            throw ValidationException::withMessages(['prompt' => __('Your previous request is still being processed.')]);
        }

        try {
            return $callback();
        } finally {
            $lock->release();
        }
    }

    private function ensureAvailable(): void
    {
        if (! $this->settings->enabled()) {
            throw ValidationException::withMessages(['prompt' => AIProviderException::describe('disabled')]);
        }
    }

    /**
     * One pending answer per user, a per-minute rate limit and the daily quota.
     */
    private function ensureAllowance(User $user): void
    {
        $pending = AiMessage::whereIn('status', AiMessageStatus::pending())
            ->whereHas('conversation', fn ($q) => $q->where('user_id', $user->id))
            ->exists();

        if ($pending) {
            throw ValidationException::withMessages(['prompt' => __('Wait for the current answer to finish, or stop it.')]);
        }

        $key = "ai-requests:{$user->id}";

        if (RateLimiter::tooManyAttempts($key, max(1, (int) config('ai.limits.per_minute')))) {
            throw ValidationException::withMessages(['prompt' => __('Too many requests. Try again in :seconds seconds.', ['seconds' => RateLimiter::availableIn($key)])]);
        }

        if ($this->usage->remainingToday($user) === 0) {
            throw ValidationException::withMessages(['prompt' => __('You have reached your daily limit of :count requests. It resets tomorrow.', ['count' => $this->settings->dailyUserLimit()])]);
        }

        RateLimiter::hit($key, 60);
    }

    /**
     * Server secrets never leave the application, even if pasted into a prompt.
     */
    private function redact(string $text): string
    {
        $secrets = array_filter([
            config('app.key'),
            config('database.connections.'.config('database.default').'.password'),
            config('mail.mailers.smtp.password'),
        ], fn ($secret) => is_string($secret) && strlen($secret) >= 8);

        return $secrets === [] ? $text : str_replace($secrets, '[redacted]', $text);
    }
}
