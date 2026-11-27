<?php

namespace App\Jobs;

use App\Models\Repository;
use App\Services\GitHub\GitHubClient;
use App\Services\GitHub\RateLimited;
use App\Services\GitHub\RepositorySynchronizer;
use Illuminate\Contracts\Queue\ShouldBeUnique;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * One synchronization per repository at a time; rate limits release the job until reset.
 */
class SyncGitHubRepository implements ShouldBeUnique, ShouldQueue
{
    use Queueable;

    public int $tries = 4;

    public int $uniqueFor = 900;

    public bool $deleteWhenMissingModels = true;

    public function __construct(public Repository $repository, public string $trigger = 'scheduled') {}

    public function uniqueId(): string
    {
        return (string) $this->repository->id;
    }

    public function handle(GitHubClient $client, RepositorySynchronizer $synchronizer): void
    {
        if (! $client->enabled()) {
            return;
        }

        try {
            $synchronizer->sync($this->repository, $this->trigger);
        } catch (RateLimited $e) {
            $this->release($e->retryAfter);
        }
    }
}
