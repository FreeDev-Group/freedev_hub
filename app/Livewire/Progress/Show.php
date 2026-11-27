<?php

namespace App\Livewire\Progress;

use App\Enums\Role;
use App\Models\User;
use App\Services\GitHub\GitHubStats;
use App\Services\MenteeProgress;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Mentee progress card: the mentee, their active mentor and administrators only.
 */
class Show extends Component
{
    #[Locked]
    public User $mentee;

    public function mount(?User $mentee = null): void
    {
        $mentee = $mentee?->exists ? $mentee : Auth::user();
        abort_unless($mentee->hasRoleEnum(Role::Mentee), 404);

        $this->authorize('viewMenteeProfile', $mentee);
        $this->mentee = $mentee;
    }

    public function render(MenteeProgress $progress, GitHubStats $github): View
    {
        $mentee = $this->mentee->load(['cohort', 'activeMentorship.mentor', 'githubAccount']);

        $evaluations = $progress->evaluations($mentee);
        $tasks = $progress->validatedTasks($mentee);
        $trainings = $progress->validatedTrainings($mentee);

        return view('livewire.progress.show', [
            'isSelf' => Auth::user()->is($mentee),
            'competencies' => $progress->competencies($mentee)->groupBy(fn ($a) => $a->skill->category->name),
            'tasks' => $tasks,
            'trainings' => $trainings,
            'evaluations' => $evaluations,
            'projects' => $progress->projects($mentee, $evaluations),
            'goals' => $mentee->developmentGoals()->orderByRaw("case when status in ('achieved', 'dropped') then 1 else 0 end")->orderBy('due_on')->get(),
            'feedback' => $progress->feedback($mentee, $evaluations),
            'timeline' => $progress->timeline($mentee, $tasks, $trainings, $evaluations),
            'chart' => $progress->evolutionChart($evaluations),
            'github' => $github->forUser($mentee),
            'averageScore' => $evaluations->isEmpty() ? null : round($evaluations->avg(fn ($e) => (float) $e->final_score), 1),
        ])->title(__('Progress card: :name', ['name' => $mentee->name]));
    }
}
