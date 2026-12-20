<?php

namespace App\Livewire\CohortObjectives;

use App\Actions\CohortObjectives\ChangeObjectiveStatus;
use App\Enums\ObjectiveStatus;
use App\Models\CohortObjective;
use App\Services\Mentorship\AchievementEvaluator;
use App\Services\Mentorship\CohortProgress;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public CohortObjective $objective;

    public function mount(CohortObjective $objective): void
    {
        $this->authorize('view', $objective);
        $this->objective = $objective;
    }

    public function setStatus(string $status, ChangeObjectiveStatus $action): void
    {
        $to = ObjectiveStatus::from($status);
        $to === ObjectiveStatus::Achieved ? $this->authorize('achieve', $this->objective) : $this->authorize('update', $this->objective);
        $action->handle(Auth::user(), $this->objective, $to);
        Flux::modal('objective-status-'.$status)->close();
        Flux::toast(__('Objective updated.'), variant: 'success');
    }

    public function render(CohortProgress $progress, AchievementEvaluator $evaluator): View
    {
        $objective = $this->objective->load(['cohort', 'items', 'mentors:id,name', 'author:id,name']);
        $user = Auth::user();

        return view('livewire.cohort-objectives.show', [
            'progress' => $progress->forObjectives(collect([$objective]))[$objective->id],
            'described' => $evaluator->describe($objective->items),
            'canAchieve' => $objective->status === ObjectiveStatus::Active && $user->can('achieve', $objective),
            'canCancel' => $objective->status === ObjectiveStatus::Active && $user->can('update', $objective),
        ])->title($objective->title);
    }
}
