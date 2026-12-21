<?php

namespace App\Livewire\Mentees;

use App\Actions\Communication\OpenDirectConversation;
use App\Actions\Mentorship\ReviewWeeklyReport;
use App\Actions\Mentorship\SaveDevelopmentGoal;
use App\Enums\GoalStatus;
use App\Models\User;
use App\Services\Communication\CommunicationAccess;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Url;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public User $mentee;

    #[Url(except: 'overview')]
    public string $tab = 'overview';

    public ?int $editingGoalId = null;

    public string $title = '';

    public string $description = '';

    public string $due_on = '';

    public string $goalStatus = 'open';

    public ?int $reviewingReportId = null;

    public string $feedback = '';

    public function mount(User $mentee): void
    {
        $this->authorize('viewMenteeProfile', $mentee);
        $this->mentee = $mentee;

        if (! in_array($this->tab, ['overview', 'onboarding', 'assessments', 'plans', 'competencies', 'training'], true)) {
            $this->tab = 'overview';
        }
    }

    public function createGoal(): void
    {
        $this->authorize('manageGoals', $this->mentee);
        $this->reset('editingGoalId', 'title', 'description', 'due_on');
        $this->goalStatus = GoalStatus::Open->value;
        $this->resetValidation();
        Flux::modal('goal-form')->show();
    }

    public function editGoal(int $id): void
    {
        $goal = $this->mentee->developmentGoals()->findOrFail($id);
        $this->authorize('update', $goal);
        $this->resetValidation();

        $this->editingGoalId = $goal->id;
        $this->title = $goal->title;
        $this->description = (string) $goal->description;
        $this->due_on = (string) $goal->due_on?->toDateString();
        $this->goalStatus = $goal->status->value;
        Flux::modal('goal-form')->show();
    }

    public function saveGoal(SaveDevelopmentGoal $action): void
    {
        $this->resetErrorBag();

        $goal = $this->editingGoalId ? $this->mentee->developmentGoals()->findOrFail($this->editingGoalId) : null;
        $goal ? $this->authorize('update', $goal) : $this->authorize('manageGoals', $this->mentee);

        $action->handle(Auth::user(), $this->mentee, $goal, [
            'title' => $this->title,
            'description' => $this->description,
            'due_on' => $this->due_on,
            'status' => $this->goalStatus,
        ]);

        Flux::modal('goal-form')->close();
        Flux::toast($goal ? __('Goal updated.') : __('Goal added.'), variant: 'success');
        $this->reset('editingGoalId', 'title', 'description', 'due_on');
    }

    public function reviewReport(int $id): void
    {
        $report = $this->mentee->weeklyReports()->findOrFail($id);
        $this->authorize('review', $report);
        $this->resetValidation();

        $this->reviewingReportId = $report->id;
        $this->feedback = (string) $report->mentor_feedback;
        Flux::modal('report-feedback')->show();
    }

    public function saveFeedback(ReviewWeeklyReport $action): void
    {
        $this->resetErrorBag();

        $report = $this->mentee->weeklyReports()->findOrFail($this->reviewingReportId);
        $this->authorize('review', $report);

        $action->handle(Auth::user(), $report, $this->feedback);

        Flux::modal('report-feedback')->close();
        Flux::toast(__('Feedback saved.'), variant: 'success');
        $this->reset('reviewingReportId', 'feedback');
    }

    /** Opens (or creates) the direct conversation with this mentee (Phase 14). */
    public function message(OpenDirectConversation $action): void
    {
        $conversation = $action->handle(Auth::user(), $this->mentee);
        $this->redirectRoute('messages.index', $conversation, navigate: true);
    }

    public function render(CommunicationAccess $access): View
    {
        $this->mentee->load(['cohort', 'activeMentorship.mentor']);

        return view('livewire.mentees.show', [
            'goals' => $this->mentee->developmentGoals()->with('author')
                ->orderByRaw("case when status in ('achieved', 'dropped') then 1 else 0 end")
                ->orderBy('due_on')->get(),
            'reports' => $this->mentee->weeklyReports()->with('reviewer')->latest('week_start')->limit(12)->get(),
            'history' => $this->mentee->menteeMentorships()->with(['mentor', 'assigner', 'ender'])->latest('started_at')->get(),
            'canManageGoals' => Auth::user()->can('manageGoals', $this->mentee),
            // Same rule as WeeklyReportPolicy::review, evaluated once for the list.
            'canReview' => Auth::user()->can('manageGoals', $this->mentee),
            'statuses' => GoalStatus::cases(),
            'canMessage' => Auth::user()->isNot($this->mentee) && $access->canDirectMessage(Auth::user(), $this->mentee),
        ])->title($this->mentee->name);
    }
}
