<?php

namespace App\Livewire\Evaluations;

use App\Enums\Permission;
use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

/**
 * Evaluations of mentees in completed projects led by the mentor.
 */
class Index extends Component
{
    #[Url(except: 'pending')]
    public string $filter = 'pending';

    #[Url(except: '')]
    public string $search = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->can(Permission::EvaluateMentees->value), 403);
    }

    /**
     * @return Collection<int, array{project: Project, mentee: User, evaluation: ?ProjectEvaluation}>
     */
    public static function rowsFor(User $mentor): Collection
    {
        return Project::query()
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $mentor->id)->where('role', ProjectRole::Lead))
            ->where('status', ProjectStatus::Completed)
            ->with(['memberships' => fn ($q) => $q->where('role', ProjectRole::Member)->with('user:id,name'), 'evaluations'])
            ->orderByRaw('closed_at is not null')
            ->latest('updated_at')
            ->get()
            ->flatMap(fn (Project $project) => $project->memberships->map(fn ($m) => [
                'project' => $project,
                'mentee' => $m->user,
                'evaluation' => $project->evaluations->firstWhere('mentee_id', $m->user_id),
            ]));
    }

    public function render(): View
    {
        $rows = self::rowsFor(Auth::user());

        return view('livewire.evaluations.index', [
            'rows' => $rows->filter(fn ($r) => match ($this->filter) {
                'published' => $r['evaluation']?->isPublished(),
                'pending' => ! $r['evaluation']?->isPublished(),
                default => true,
            })->filter(fn ($r) => $this->search === ''
                || str_contains(mb_strtolower($r['mentee']->name.' '.$r['project']->name), mb_strtolower($this->search)))
                ->values(),
            'pendingCount' => $rows->reject(fn ($r) => $r['evaluation']?->isPublished())->count(),
        ])->title(__('Evaluations'));
    }
}
