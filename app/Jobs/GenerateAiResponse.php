<?php

namespace App\Jobs;

use App\Models\AiMessage;
use App\Services\AI\AIChatService;
use App\Services\AI\AIProviderException;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Queue\TimeoutExceededException;
use Throwable;

/**
 * Generates one FreeDev AI answer on the dedicated AI queue (config/ai.php),
 * never on the e-mail/notification worker.
 *
 * - Unique per message: a retry or duplicate delivery never runs twice.
 * - Released (not failed) while every generation slot is busy, until the
 *   queue wait limit; the service fails the answer as "busy" after that.
 * - $timeout = request timeout + 60 s, below the AI connection's retry_after.
 */
class GenerateAiResponse implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    /** Releases while waiting for a slot are not failures: bounded by retryUntil(). */
    public int $tries = 0;

    public int $maxExceptions = 1;

    public bool $failOnTimeout = true;

    public int $timeout;

    public function __construct(public int $messageId, int $timeout)
    {
        $this->timeout = $timeout;
        $this->onConnection(config('ai.queue.connection'));
        $this->onQueue(config('ai.queue.name'));
    }

    public function uniqueId(): string
    {
        return (string) $this->messageId;
    }

    public function uniqueFor(): int
    {
        return (int) config('ai.queue.max_wait') + $this->timeout;
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addSeconds((int) config('ai.queue.max_wait') + $this->timeout);
    }

    public function handle(AIChatService $chat): void
    {
        if (($delay = $chat->generate($this->messageId)) !== null) {
            $this->release($delay);
        }
    }

    public function failed(?Throwable $exception): void
    {
        $message = AiMessage::find($this->messageId);

        if ($message !== null) {
            app(AIChatService::class)->fail($message, $exception instanceof TimeoutExceededException ? AIProviderException::TIMEOUT : 'error');
        }
    }
}
