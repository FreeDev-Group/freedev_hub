<?php

namespace App\Services\GitHub;

use App\Enums\SyncStatus;
use App\Jobs\SyncGitHubRepository;
use App\Models\GitHubSyncRun;
use App\Models\Repository;
use Illuminate\Database\Eloquent\Collection;

/**
 * Applies verified webhook events to linked repositories. Events for repositories that no
 * project links are ignored. Activity is informational and never validates work.
 */
class WebhookProcessor
{
    public const EVENTS = ['push', 'issues', 'pull_request', 'pull_request_review', 'installation', 'installation_repositories'];

    public function __construct(private ActivityRecorder $recorder) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return int activity rows written
     */
    public function handle(string $event, array $payload): int
    {
        if (in_array($event, ['installation', 'installation_repositories'], true)) {
            $this->installation($payload);

            return 0;
        }

        $repositories = $this->linked((string) ($payload['repository']['full_name'] ?? ''));
        $written = 0;

        foreach ($repositories as $repository) {
            if (isset($payload['installation']['id']) && ! $repository->installation_id) {
                $repository->forceFill(['installation_id' => (int) $payload['installation']['id']])->save();
            }

            $rows = match ($event) {
                'push' => array_map(fn ($c) => $this->recorder->pushCommit((array) $c, $payload['sender'] ?? null), (array) ($payload['commits'] ?? [])),
                'issues' => [$this->recorder->issue((array) ($payload['issue'] ?? []))],
                'pull_request' => [$this->recorder->pullRequest((array) ($payload['pull_request'] ?? []))],
                'pull_request_review' => [$this->recorder->review((array) ($payload['review'] ?? []), (array) ($payload['pull_request'] ?? []))],
                default => [],
            };

            $count = $this->recorder->store($repository, $rows);
            $written += $count;

            GitHubSyncRun::create([
                'repository_id' => $repository->id,
                'repository_name' => $repository->full_name,
                'trigger' => 'webhook',
                'status' => SyncStatus::Succeeded,
                'counts' => [$event => $count],
                'started_at' => now(),
                'finished_at' => now(),
            ]);
        }

        return $written;
    }

    /**
     * Tracks App installation changes; newly accessible repositories are synchronized.
     *
     * @param  array<string, mixed>  $payload
     */
    private function installation(array $payload): void
    {
        $installationId = (int) ($payload['installation']['id'] ?? 0);
        $action = (string) ($payload['action'] ?? '');

        $added = in_array($action, ['created', 'unsuspend'], true) ? ($payload['repositories'] ?? []) : ($payload['repositories_added'] ?? []);
        $removed = in_array($action, ['deleted', 'suspend'], true) ? null : ($payload['repositories_removed'] ?? []);

        if ($removed === null) {
            Repository::where('installation_id', $installationId)->update(['installation_id' => null]);
        } else {
            foreach ($removed as $repo) {
                Repository::whereKey($this->linked((string) ($repo['full_name'] ?? ''))->modelKeys())->update(['installation_id' => null]);
            }
        }

        if ($installationId && $action !== 'deleted' && $action !== 'suspend') {
            foreach ($added as $repo) {
                foreach ($this->linked((string) ($repo['full_name'] ?? '')) as $repository) {
                    $repository->forceFill(['installation_id' => $installationId])->save();
                    SyncGitHubRepository::dispatch($repository, 'installation');
                }
            }
        }
    }

    /**
     * Repository names are case-insensitive on GitHub.
     *
     * @return Collection<int, Repository>
     */
    private function linked(string $fullName): Collection
    {
        if ($fullName === '' || ! preg_match('#^[A-Za-z0-9-]+/[A-Za-z0-9._-]+$#', $fullName)) {
            return new Collection;
        }

        return Repository::where('provider', 'github')->whereRaw('lower(full_name) = ?', [strtolower($fullName)])->get();
    }
}
