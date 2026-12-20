<?php

namespace App\Livewire\Mentees;

use App\Actions\Onboarding\ApproveOnboarding;
use App\Actions\Onboarding\CompleteOnboardingStep;
use App\Models\OnboardingStep;
use App\Models\User;
use App\Services\Mentorship\OnboardingProgress;
use App\Services\System\AuditLogger;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/**
 * Onboarding checklist on the mentee profile: the mentee confirms their own steps, the active mentor
 * confirms mentor steps, sets whether GitHub is required and approves the onboarding.
 */
class Onboarding extends Component
{
    #[Locked]
    public User $mentee;

    public string $approvalNote = '';

    public function mount(User $mentee): void
    {
        $this->mentee = $mentee;
        $this->authorize('view', app(OnboardingProgress::class)->ensure($mentee));
    }

    public function complete(int $stepId, CompleteOnboardingStep $action): void
    {
        $onboarding = app(OnboardingProgress::class)->ensure($this->mentee);
        $this->authorize('view', $onboarding);

        $action->handle(Auth::user(), $onboarding, OnboardingStep::findOrFail($stepId));
        Flux::toast(__('Step completed.'), variant: 'success');
    }

    public function toggleGitHub(): void
    {
        $onboarding = app(OnboardingProgress::class)->ensure($this->mentee);
        $this->authorize('manage', $onboarding);
        abort_if($onboarding->isCompleted(), 422);

        $onboarding->update(['requires_github' => ! $onboarding->requires_github]);
        app(AuditLogger::class)->record('onboarding.github_requirement', $this->mentee, ['required' => $onboarding->requires_github]);
        Flux::toast($onboarding->requires_github ? __('GitHub connection is now required.') : __('GitHub connection is no longer required.'), variant: 'success');
    }

    public function approve(ApproveOnboarding $action): void
    {
        $onboarding = app(OnboardingProgress::class)->ensure($this->mentee);
        $this->authorize('manage', $onboarding);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $onboarding, $this->approvalNote);
        Flux::modal('approve-onboarding')->close();
        Flux::toast(__('Onboarding approved.'), variant: 'success');
        $this->reset('approvalNote');
    }

    public function render(): View
    {
        $checklist = app(OnboardingProgress::class)->checklist($this->mentee);

        return view('livewire.mentees.onboarding', [
            'checklist' => $checklist,
            'onboarding' => $checklist['onboarding'],
            'canManage' => Auth::user()->can('manage', $checklist['onboarding']),
            'isMentee' => Auth::user()->is($this->mentee),
        ]);
    }
}
