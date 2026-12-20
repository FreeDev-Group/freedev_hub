<?php

namespace App\Livewire\Mentees;

use App\Actions\Assessments\StartInitialAssessment;
use App\Enums\EvaluationStatus;
use App\Models\InitialAssessment;
use App\Models\User;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Initial assessment history on the mentee profile (drafts are hidden from the mentee). */
class Assessments extends Component
{
    #[Locked]
    public User $mentee;

    public function mount(User $mentee): void
    {
        $this->authorize('viewMenteeProfile', $mentee);
        $this->mentee = $mentee;
    }

    public function start(StartInitialAssessment $action): void
    {
        $this->authorize('create', [InitialAssessment::class, $this->mentee]);

        $this->redirectRoute('assessments.show', $action->handle(Auth::user(), $this->mentee), navigate: true);
    }

    public function render(): View
    {
        $user = Auth::user();
        $assessments = $this->mentee->initialAssessments()->with('assessor')->latest('assessed_on')->latest('id')->get()
            ->filter(fn (InitialAssessment $a) => $user->can('view', $a->setRelation('mentee', $this->mentee)));
        $baselineId = $assessments->where('status', EvaluationStatus::Published)->sortBy('published_at')->first()?->id;

        return view('livewire.mentees.assessments', [
            'assessments' => $assessments,
            'baselineId' => $baselineId,
            'canCreate' => $user->can('create', [InitialAssessment::class, $this->mentee]),
            'hasDraft' => $assessments->contains(fn ($a) => ! $a->isPublished()),
        ]);
    }
}
