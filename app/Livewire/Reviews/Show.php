<?php

namespace App\Livewire\Reviews;

use App\Actions\Reviews\ReviewSubmission;
use App\Enums\ReviewDecision;
use App\Models\Submission;
use App\Models\Task;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public Submission $submission;

    public string $feedback = '';

    public function mount(Submission $submission): void
    {
        $this->authorize('view', $submission);
        $this->submission = $submission;
    }

    public function approve(ReviewSubmission $action): void
    {
        $this->decide($action, ReviewDecision::Approved);
    }

    public function requestChanges(ReviewSubmission $action): void
    {
        $this->decide($action, ReviewDecision::ChangesRequested);
    }

    protected function decide(ReviewSubmission $action, ReviewDecision $decision): void
    {
        $this->authorize('review', $this->submission);
        $this->resetErrorBag();

        Flux::modals()->close();
        $action->handle(Auth::user(), $this->submission, $decision, $this->feedback);

        session()->flash('toast', ['text' => $decision === ReviewDecision::Approved ? __('Work validated.') : __('Changes requested. The mentee can resume work.')]);
        $this->redirectRoute('reviews.index', navigate: true);
    }

    public function render(): View
    {
        $this->submission->refresh()->load(['submitter', 'evidences', 'review.reviewer']);
        $work = $this->submission->submittable;
        $work->loadMissing($work instanceof Task ? ['project', 'assignees', 'skills', 'milestone'] : ['training.skills', 'mentee']);

        return view('livewire.reviews.show', [
            'work' => $work,
            'history' => $work->submissions()->whereKeyNot($this->submission->id)->with(['submitter', 'evidences', 'review.reviewer'])->get(),
            'canReview' => $this->submission->isPending() && Auth::user()->can('review', $this->submission),
        ])->title(__('Review: :title', ['title' => $work->reviewTitle()]));
    }
}
