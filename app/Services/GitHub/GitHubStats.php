<?php

namespace App\Services\GitHub;

use App\Enums\GitHubActivityType;
use App\Models\GitHubAccount;
use App\Models\GitHubActivity;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Activity indicators aggregated in the database. They describe GitHub activity only and are
 * never used for progression, validation or evaluation scores.
 */
class GitHubStats
{
    /**
     * @return array{totals: array<string, int>, contributors: Collection<int, array<string, mixed>>, recent: Collection<int, GitHubActivity>}
     */
    public function forProject(Project $project): array
    {
        $repositoryIds = $project->repositories()->pluck('id');
        $base = fn () => GitHubActivity::whereIn('repository_id', $repositoryIds);

        $rows = $base()->selectRaw('actor_github_id, max(actor_login) as login, type, count(*) as total, max(occurred_at) as last_at')
            ->groupBy('actor_github_id', 'type')->toBase()->get();

        $accounts = GitHubAccount::whereIn('github_id', $rows->pluck('actor_github_id')->filter()->unique())
            ->with('user:id,name')->get()->keyBy('github_id');
        $memberIds = $project->memberships()->pluck('user_id');

        $contributors = $rows->groupBy(fn ($r) => $r->actor_github_id ?? 'login:'.$r->login)->map(function (Collection $group) use ($accounts, $memberIds) {
            $account = $accounts->get($group->first()->actor_github_id);

            return [
                'login' => $account?->login ?? $group->first()->login,
                'user' => $account?->user,
                'member' => $account && $memberIds->contains($account->user_id),
                'counts' => $this->counts($group),
                'total' => (int) $group->sum('total'),
                'last_at' => $group->max('last_at'),
            ];
        })->sortByDesc('total')->values();

        return [
            'totals' => $this->counts($base()->selectRaw('type, count(*) as total')->groupBy('type')->toBase()->get()),
            'contributors' => $contributors,
            'recent' => $base()->with('repository:id,full_name')->latest('occurred_at')->limit(15)->get(),
        ];
    }

    /**
     * Individual indicators for a user's verified GitHub account, limited to repositories of
     * projects the user belongs to. Null when no account is linked.
     *
     * @return array{account: GitHubAccount, counts: array<string, int>, total: int, last_at: ?string, projects: Collection<int, array<string, mixed>>}|null
     */
    public function forUser(User $user): ?array
    {
        $account = $user->githubAccount;
        if (! $account) {
            return null;
        }

        $rows = GitHubActivity::query()
            ->join('repositories', 'repositories.id', '=', 'github_activities.repository_id')
            ->join('project_members', fn ($j) => $j->on('project_members.project_id', '=', 'repositories.project_id')->where('project_members.user_id', $user->id))
            ->join('projects', 'projects.id', '=', 'repositories.project_id')
            ->where('github_activities.actor_github_id', $account->github_id)
            ->selectRaw('projects.id as project_id, projects.name as project_name, github_activities.type, count(*) as total, max(github_activities.occurred_at) as last_at')
            ->groupBy('projects.id', 'projects.name', 'github_activities.type')
            ->toBase()->get();

        return [
            'account' => $account,
            'counts' => $this->counts($rows),
            'total' => (int) $rows->sum('total'),
            'last_at' => $rows->max('last_at'),
            'projects' => $rows->groupBy('project_id')->map(fn (Collection $g) => [
                'id' => $g->first()->project_id,
                'name' => $g->first()->project_name,
                'counts' => $this->counts($g),
            ])->values(),
        ];
    }

    /**
     * @param  Collection<int, object>  $rows  with "type" and "total"
     * @return array<string, int>
     */
    private function counts(Collection $rows): array
    {
        $counts = array_fill_keys(array_map(fn ($t) => $t->value, GitHubActivityType::cases()), 0);

        foreach ($rows as $row) {
            $type = $row->type instanceof GitHubActivityType ? $row->type->value : $row->type;
            $counts[$type] = ($counts[$type] ?? 0) + (int) $row->total;
        }

        return $counts;
    }
}
