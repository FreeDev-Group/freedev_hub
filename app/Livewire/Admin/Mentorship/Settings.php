<?php

namespace App\Livewire\Admin\Mentorship;

use App\Actions\Assessments\SaveAssessmentCriterion;
use App\Actions\Onboarding\SaveOnboardingStep;
use App\Enums\OnboardingCheck;
use App\Enums\OnboardingStepMode;
use App\Enums\Permission;
use App\Models\AssessmentCriterion;
use App\Models\OnboardingStep;
use App\Models\SkillCategory;
use App\Services\System\AuditLogger;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Onboarding checklist and initial assessment criteria (administrators). */
class Settings extends Component
{
    #[Locked]
    public ?int $stepId = null;

    /** @var array<string, mixed> */
    public array $step = ['title' => '', 'description' => '', 'mode' => 'mentee', 'check_key' => '', 'is_required' => true];

    #[Locked]
    public ?int $criterionId = null;

    /** @var array<string, string> */
    public array $criterion = ['name' => '', 'description' => '', 'skill_id' => ''];

    public function mount(): void
    {
        abort_unless(Auth::user()->can(Permission::ConfigureMentorship->value), 403);
    }

    public function editStep(?int $id = null): void
    {
        $this->resetValidation();
        $model = $id ? OnboardingStep::findOrFail($id) : null;
        $this->stepId = $model?->id;
        $this->step = [
            'title' => (string) $model?->title, 'description' => (string) $model?->description,
            'mode' => $model?->mode->value ?? OnboardingStepMode::Mentee->value, 'check_key' => (string) $model?->check_key?->value,
            'is_required' => $model?->is_required ?? true,
        ];
        Flux::modal('step-form')->show();
    }

    public function saveStep(SaveOnboardingStep $action): void
    {
        abort_unless(Auth::user()->can(Permission::ConfigureMentorship->value), 403);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->stepId ? OnboardingStep::findOrFail($this->stepId) : null, [...$this->step, 'check_key' => $this->step['check_key'] ?: null]);
        Flux::modal('step-form')->close();
        Flux::toast(__('Onboarding step saved.'), variant: 'success');
    }

    public function moveStep(int $id, int $direction): void
    {
        abort_unless(Auth::user()->can(Permission::ConfigureMentorship->value), 403);
        $steps = OnboardingStep::ordered()->get()->values()->all();
        $index = collect($steps)->search(fn ($s) => $s->id === $id);
        $target = $index === false ? null : $index + ($direction < 0 ? -1 : 1);

        if ($target === null || ! isset($steps[$target])) {
            return;
        }

        [$steps[$index], $steps[$target]] = [$steps[$target], $steps[$index]];
        foreach ($steps as $i => $step) {
            $step->update(['position' => $i + 1]);
        }
    }

    public function toggleStepArchive(int $id): void
    {
        abort_unless(Auth::user()->can(Permission::ConfigureMentorship->value), 403);
        $step = OnboardingStep::findOrFail($id);
        $step->update(['archived_at' => $step->archived_at ? null : now()]);
        app(AuditLogger::class)->record($step->archived_at ? 'onboarding_step.archived' : 'onboarding_step.restored', $step);
    }

    public function editCriterion(?int $id = null): void
    {
        $this->resetValidation();
        $model = $id ? AssessmentCriterion::findOrFail($id) : null;
        $this->criterionId = $model?->id;
        $this->criterion = ['name' => (string) $model?->name, 'description' => (string) $model?->description, 'skill_id' => (string) $model?->skill_id];
        Flux::modal('criterion-form')->show();
    }

    public function saveCriterion(SaveAssessmentCriterion $action): void
    {
        abort_unless(Auth::user()->can(Permission::ConfigureMentorship->value), 403);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->criterionId ? AssessmentCriterion::findOrFail($this->criterionId) : null,
            [...$this->criterion, 'skill_id' => $this->criterion['skill_id'] === '' ? null : (int) $this->criterion['skill_id']]);
        Flux::modal('criterion-form')->close();
        Flux::toast(__('Criterion saved.'), variant: 'success');
    }

    public function toggleCriterionArchive(int $id): void
    {
        abort_unless(Auth::user()->can(Permission::ConfigureMentorship->value), 403);
        $criterion = AssessmentCriterion::findOrFail($id);
        $criterion->update(['archived_at' => $criterion->archived_at ? null : now()]);
        app(AuditLogger::class)->record($criterion->archived_at ? 'assessment_criterion.archived' : 'assessment_criterion.restored', $criterion);
    }

    public function render(): View
    {
        return view('livewire.admin.mentorship.settings', [
            'steps' => OnboardingStep::ordered()->get(),
            'criteria' => AssessmentCriterion::with('skill:id,name')->orderBy('position')->orderBy('id')->get(),
            'modes' => OnboardingStepMode::cases(),
            'checks' => OnboardingCheck::cases(),
            'categories' => SkillCategory::with(['skills' => fn ($q) => $q->available()->orderBy('name')])->orderBy('position')->get(),
            'thresholds' => config('mentorship'),
        ])->title(__('Onboarding and assessment'));
    }
}
