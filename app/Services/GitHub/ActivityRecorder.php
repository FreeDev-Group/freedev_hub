<?php

namespace App\Services\GitHub;

use App\Enums\GitHubActivityType;
use App\Models\GitHubAccount;
use App\Models\GitHubActivity;
use App\Models\Repository;
use Illuminate\Support\Carbon;
use Illuminate\Support\Str;

/**
 * Maps GitHub API / webhook objects to deduplicated activity rows
 * (unique per repository, type and GitHub id). Activity is informational only:
 * nothing here touches tasks, submissions, reviews or competency assessments.
 */
class ActivityRecorder
{
    /**
     * Commit from the REST API (/repos/{repo}/commits).
     *
     * @param  array<string, mixed>  $commit
     */
    public function apiCommit(array $commit): ?array
    {
        if (! isset($commit['sha'])) {
            return null;
        }

        return $this->row(GitHubActivityType::Commit, $commit['sha'], null, $commit['author'] ?? null,
            $this->firstLine($commit['commit']['message'] ?? ''), null, $commit['html_url'] ?? null,
            $commit['commit']['author']['date'] ?? $commit['commit']['committer']['date'] ?? null);
    }

    /**
     * Commit from a push webhook. Push payloads carry the author's login but not their
     * GitHub id; the id is resolved from the sender or a verified account, and scheduled
     * reconciliation later overwrites it with the API value.
     *
     * @param  array<string, mixed>  $commit
     * @param  array<string, mixed>|null  $sender
     */
    public function pushCommit(array $commit, ?array $sender): ?array
    {
        if (! isset($commit['id'])) {
            return null;
        }

        $login = $commit['author']['username'] ?? null;
        $actor = null;

        if ($login && strcasecmp($login, (string) ($sender['login'] ?? '')) === 0) {
            $actor = $sender;
        } elseif ($login) {
            $id = GitHubAccount::where('login', $login)->value('github_id');
            $actor = ['id' => $id, 'login' => $login];
        }

        return $this->row(GitHubActivityType::Commit, $commit['id'], null, $actor,
            $this->firstLine($commit['message'] ?? ''), null, $commit['url'] ?? null, $commit['timestamp'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $issue
     */
    public function issue(array $issue): ?array
    {
        if (! isset($issue['id']) || isset($issue['pull_request'])) {
            return null; // the issues API also lists pull requests
        }

        return $this->row(GitHubActivityType::Issue, $issue['id'], $issue['number'] ?? null, $issue['user'] ?? null,
            $issue['title'] ?? null, $issue['state'] ?? null, $issue['html_url'] ?? null, $issue['created_at'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $pull
     */
    public function pullRequest(array $pull): ?array
    {
        if (! isset($pull['id'])) {
            return null;
        }

        $state = filled($pull['merged_at'] ?? null) ? 'merged' : ($pull['state'] ?? null);

        return $this->row(GitHubActivityType::PullRequest, $pull['id'], $pull['number'] ?? null, $pull['user'] ?? null,
            $pull['title'] ?? null, $state, $pull['html_url'] ?? null, $pull['created_at'] ?? null);
    }

    /**
     * @param  array<string, mixed>  $review
     * @param  array<string, mixed>  $pull
     */
    public function review(array $review, array $pull): ?array
    {
        if (! isset($review['id']) || blank($review['submitted_at'] ?? null)) {
            return null; // pending (unsubmitted) reviews are private to their author
        }

        return $this->row(GitHubActivityType::Review, $review['id'], $pull['number'] ?? null, $review['user'] ?? null,
            $pull['title'] ?? null, isset($review['state']) ? strtolower($review['state']) : null,
            $review['html_url'] ?? null, $review['submitted_at']);
    }

    /**
     * Upserts rows for a repository; returns the number of rows written.
     *
     * @param  iterable<array<string, mixed>|null>  $rows
     */
    public function store(Repository $repository, iterable $rows): int
    {
        $now = now();
        $count = 0;
        $batch = [];

        foreach ($rows as $row) {
            if ($row === null) {
                continue;
            }

            $batch[] = $row + ['repository_id' => $repository->id, 'created_at' => $now, 'updated_at' => $now];
            $count++;

            if (count($batch) === 200) {
                $this->flush($batch);
                $batch = [];
            }
        }

        $this->flush($batch);

        return $count;
    }

    /**
     * @param  list<array<string, mixed>>  $batch
     */
    private function flush(array $batch): void
    {
        if ($batch !== []) {
            GitHubActivity::upsert($batch, ['repository_id', 'type', 'external_id'],
                ['number', 'actor_github_id', 'actor_login', 'title', 'state', 'url', 'occurred_at', 'updated_at']);
        }
    }

    /**
     * @param  array<string, mixed>|null  $actor
     * @return array<string, mixed>
     */
    private function row(GitHubActivityType $type, string|int $externalId, ?int $number, ?array $actor, ?string $title, ?string $state, ?string $url, ?string $occurredAt): array
    {
        return [
            'type' => $type->value,
            'external_id' => Str::limit((string) $externalId, 100, ''),
            'number' => $number,
            'actor_github_id' => isset($actor['id']) ? (int) $actor['id'] : null,
            'actor_login' => isset($actor['login']) ? Str::limit((string) $actor['login'], 100, '') : null,
            'title' => $title !== null ? Str::limit($title, 250) : null,
            'state' => $state !== null ? Str::limit($state, 30, '') : null,
            'url' => $url !== null && str_starts_with($url, 'https://github.com/') ? Str::limit($url, 500, '') : null,
            'occurred_at' => $occurredAt ? Carbon::parse($occurredAt)->setTimezone(config('app.timezone')) : now(),
        ];
    }

    private function firstLine(string $message): string
    {
        return trim(strtok($message, "\n") ?: '');
    }
}
