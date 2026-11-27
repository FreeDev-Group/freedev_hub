<?php

namespace App\Services\GitHub;

use App\Enums\SyncStatus;
use App\Models\GitHubSyncRun;
use App\Models\Repository;
use Illuminate\Support\Carbon;
use Throwable;

/**
 * Pulls repository metadata, commits, issues, pull requests and code reviews through the
 * GitHub App installation. Incremental (since last success, with overlap); first run covers
 * INITIAL_DAYS. Every run is recorded in github_sync_runs with a sanitized error.
 */
class RepositorySynchronizer
{
    public const INITIAL_DAYS = 90;

    /** Upper bound of pull requests whose reviews are fetched per run (API budget). */
    public const MAX_REVIEWED_PULLS = 50;

    public function __construct(private GitHubClient $client, private ActivityRecorder $recorder) {}

    /**
     * @throws RateLimited so queued jobs can be released until the limit resets
     */
    public function sync(Repository $repository, string $trigger): GitHubSyncRun
    {
        $run = GitHubSyncRun::create([
            'repository_id' => $repository->id,
            'repository_name' => $repository->full_name,
            'trigger' => $trigger,
            'status' => SyncStatus::Running,
            'started_at' => now(),
        ]);
        $repository->forceFill(['sync_status' => SyncStatus::Running])->save();

        try {
            $counts = $this->pull($repository);
        } catch (RateLimited $e) {
            $this->fail($repository, $run, $e->getMessage());

            throw $e;
        } catch (GitHubException $e) {
            if ($e->status === 404) {
                $repository->forceFill(['installation_id' => null])->save();
            }

            return $this->fail($repository, $run, $e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->fail($repository, $run, __('Unexpected error during synchronization.'));
        }

        $repository->forceFill(['sync_status' => SyncStatus::Succeeded, 'sync_error' => null, 'last_synced_at' => $run->started_at])->save();
        $run->update(['status' => SyncStatus::Succeeded, 'counts' => $counts, 'finished_at' => now()]);

        return $run;
    }

    /**
     * @return array<string, int>
     */
    private function pull(Repository $repository): array
    {
        $installation = $repository->installation_id ?: $this->client->installationIdFor($repository->full_name);
        $repo = $this->client->get($installation, "/repos/{$repository->full_name}");

        $repository->forceFill([
            'installation_id' => $installation,
            'github_id' => $repo['id'] ?? null,
            'default_branch' => isset($repo['default_branch']) ? mb_substr($repo['default_branch'], 0, 255) : null,
            'is_private' => $repo['private'] ?? null,
        ])->save();

        $since = ($repository->last_synced_at?->copy()->subHour() ?? now()->subDays(self::INITIAL_DAYS))->utc();
        $iso = $since->toIso8601ZuluString();
        $path = "/repos/{$repository->full_name}";

        try {
            $commits = $this->recorder->store($repository, $this->map(
                $this->client->paginate($installation, "{$path}/commits", ['since' => $iso, 'per_page' => 100]),
                fn ($c) => $this->recorder->apiCommit($c),
            ));
        } catch (GitHubException $e) {
            if ($e->status !== 409) { // 409: empty repository
                throw $e;
            }
            $commits = 0;
        }

        $issues = $this->recorder->store($repository, $this->map(
            $this->client->paginate($installation, "{$path}/issues", ['state' => 'all', 'since' => $iso, 'per_page' => 100]),
            fn ($i) => $this->recorder->issue($i),
        ));

        // The pulls endpoint has no "since": read by most recently updated and stop at the window.
        $pulls = [];
        foreach ($this->client->paginate($installation, "{$path}/pulls", ['state' => 'all', 'sort' => 'updated', 'direction' => 'desc', 'per_page' => 100]) as $pull) {
            if (Carbon::parse($pull['updated_at'] ?? 'now')->lt($since)) {
                break;
            }
            $pulls[] = $pull;
        }
        $pullCount = $this->recorder->store($repository, array_map(fn ($p) => $this->recorder->pullRequest($p), $pulls));

        $reviews = 0;
        foreach (array_slice($pulls, 0, self::MAX_REVIEWED_PULLS) as $pull) {
            $reviews += $this->recorder->store($repository, $this->map(
                $this->client->paginate($installation, "{$path}/pulls/{$pull['number']}/reviews", ['per_page' => 100], 3),
                fn ($r) => $this->recorder->review($r, $pull),
            ));
        }

        return ['commits' => $commits, 'issues' => $issues, 'pull_requests' => $pullCount, 'reviews' => $reviews];
    }

    private function map(iterable $items, callable $fn): \Generator
    {
        foreach ($items as $item) {
            yield $fn($item);
        }
    }

    private function fail(Repository $repository, GitHubSyncRun $run, string $message): GitHubSyncRun
    {
        $message = mb_substr($message, 0, 500);
        $repository->forceFill(['sync_status' => SyncStatus::Failed, 'sync_error' => $message])->save();
        $run->update(['status' => SyncStatus::Failed, 'error' => $message, 'finished_at' => now()]);

        return $run;
    }
}
