<?php

namespace App\Jobs;

use App\Services\GitHub\GitHubClient;
use App\Services\GitHub\WebhookProcessor;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class ProcessGitHubWebhook implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public array $backoff = [30, 120];

    /**
     * @param  array<string, mixed>  $payload  verified, trimmed webhook payload
     */
    public function __construct(public string $event, public array $payload) {}

    public function handle(GitHubClient $client, WebhookProcessor $processor): void
    {
        if ($client->enabled()) {
            $processor->handle($this->event, $this->payload);
        }
    }
}
