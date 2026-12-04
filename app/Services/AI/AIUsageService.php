<?php

namespace App\Services\AI;

use App\Enums\AiMessageStatus;
use App\Models\AiMessage;
use App\Models\AiUsageLog;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Request accounting: daily quotas and operational statistics. One usage log
 * per request (an initial question or a retry); content is never stored here.
 */
class AIUsageService
{
    public function __construct(private readonly AISettings $settings) {}

    /**
     * Requests counted against today's quota. Failures caused by the service are not counted.
     */
    public function usedToday(User $user): int
    {
        return AiUsageLog::where('user_id', $user->id)
            ->where('created_at', '>=', now()->startOfDay())
            ->where('status', '!=', AiMessageStatus::Failed->value)
            ->count();
    }

    /** Remaining requests today, or null when unlimited. */
    public function remainingToday(User $user): ?int
    {
        $limit = $this->settings->dailyUserLimit();

        return $limit === 0 ? null : max(0, $limit - $this->usedToday($user));
    }

    public function start(AiMessage $message, User $user): AiUsageLog
    {
        return AiUsageLog::create([
            'user_id' => $user->id,
            'ai_conversation_id' => $message->ai_conversation_id,
            'ai_message_id' => $message->id,
            'provider' => (string) $message->provider,
            'model' => (string) $message->model,
            'status' => AiMessageStatus::Queued,
        ]);
    }

    /**
     * Copies the outcome of the message to its latest usage log.
     */
    public function record(AiMessage $message): void
    {
        AiUsageLog::where('ai_message_id', $message->id)->latest('id')->limit(1)->first()?->update([
            'status' => $message->status,
            'prompt_tokens' => $message->prompt_tokens,
            'completion_tokens' => $message->completion_tokens,
            'duration_ms' => $message->duration_ms,
            'error_code' => $message->error_code,
        ]);
    }

    /**
     * @return array{total: int, completed: int, failed: int, cancelled: int, average_ms: ?int, prompt_tokens: int, completion_tokens: int}
     */
    public function stats(?CarbonInterface $since = null): array
    {
        $completed = AiMessageStatus::Completed->value;

        $row = AiUsageLog::query()
            ->when($since, fn ($q) => $q->where('created_at', '>=', $since))
            ->toBase()
            ->selectRaw('COUNT(*) AS total')
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS completed', [$completed])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS failed', [AiMessageStatus::Failed->value])
            ->selectRaw('SUM(CASE WHEN status = ? THEN 1 ELSE 0 END) AS cancelled', [AiMessageStatus::Cancelled->value])
            ->selectRaw('AVG(CASE WHEN status = ? THEN duration_ms END) AS average_ms', [$completed])
            ->selectRaw('COALESCE(SUM(prompt_tokens), 0) AS prompt_tokens')
            ->selectRaw('COALESCE(SUM(completion_tokens), 0) AS completion_tokens')
            ->first();

        return [
            'total' => (int) $row->total,
            'completed' => (int) $row->completed,
            'failed' => (int) $row->failed,
            'cancelled' => (int) $row->cancelled,
            'average_ms' => $row->average_ms !== null ? (int) round((float) $row->average_ms) : null,
            'prompt_tokens' => (int) $row->prompt_tokens,
            'completion_tokens' => (int) $row->completion_tokens,
        ];
    }

    /**
     * @return array{queued: int, generating: int}
     */
    public function pending(): array
    {
        $counts = AiMessage::whereIn('status', AiMessageStatus::pending())
            ->toBase()->selectRaw('status, COUNT(*) AS aggregate')->groupBy('status')->pluck('aggregate', 'status');

        return [
            'queued' => (int) ($counts[AiMessageStatus::Queued->value] ?? 0),
            'generating' => (int) ($counts[AiMessageStatus::Generating->value] ?? 0),
        ];
    }
}
