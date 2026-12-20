<?php

namespace App\Livewire\Assessments;

use App\Actions\Assessments\PublishInitialAssessment;
use App\Actions\Assessments\SaveInitialAssessment;
use App\Enums\CompetencyLevel;
use App\Models\InitialAssessment;
use App\Models\SkillCategory;
use App\Services\Mentorship\AssessmentComparison;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public InitialAssessment $assessment;

    public string $assessed_on = '';

    public string $learning_objectives = '';

    public string $summary = '';

    public string $recommendations = '';

    public string $evidence_url = '';

    /** @var array<int, array{level: string, comment: string}> */
    public array $scores = [];

    /** @var list<string> */
    public array $skill_ids = [];

    public function mount(InitialAssessment $assessment): void
    {
        $this->authorize('view', $assessment);
        $this->assessment = $assessment;
        $this->fillForm();
    }

    protected function fillForm(): void
    {
        $a = $this->assessment;
        $this->assessed_on = $a->assessed_on->toDateString();
        $this->learning_objectives = (string) $a->learning_objectives;
        $this->summary = (string) $a->summary;
        $this->recommendations = (string) $a->recommendations;
        $this->evidence_url = (string) $a->evidence_url;
        $rows = $a->scores()->get();
        $this->scores = $rows->mapWithKeys(fn ($s) => [$s->id => ['level' => $s->level === null ? '' : (string) $s->level->value, 'comment' => (string) $s->comment]])->all();
        $this->skill_ids = $rows->whereNull('assessment_criterion_id')->pluck('skill_id')->map(fn ($id) => (string) $id)->values()->all();
    }

    protected function input(): array
    {
        return [
            'assessed_on' => $this->assessed_on, 'learning_objectives' => $this->learning_objectives, 'summary' => $this->summary,
            'recommendations' => $this->recommendations, 'evidence_url' => $this->evidence_url, 'scores' => $this->scores,
            'skill_ids' => array_map('intval', array_filter($this->skill_ids)),
        ];
    }

    public function save(SaveInitialAssessment $action): void
    {
        $this->authorize('update', $this->assessment);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->assessment, $this->input());
        $this->fillForm();
        Flux::toast(__('Draft saved.'), variant: 'success');
    }

    public function publish(SaveInitialAssessment $save, PublishInitialAssessment $publish): void
    {
        $this->authorize('publish', $this->assessment);
        $this->resetErrorBag();
        Flux::modal('publish-assessment')->close();

        $save->handle(Auth::user(), $this->assessment, $this->input());
        $publish->handle(Auth::user(), $this->assessment);
        Flux::toast(__('Assessment published.'), variant: 'success');
    }

    public function render(): View
    {
        $this->assessment->load(['mentee', 'assessor']);
        $editable = Auth::user()->can('update', $this->assessment);

        return view('livewire.assessments.show', [
            'editable' => $editable,
            'rows' => app(AssessmentComparison::class)->rows($this->assessment),
            'levels' => CompetencyLevel::cases(),
            'categories' => $editable ? SkillCategory::with(['skills' => fn ($q) => $q->available()->orderBy('name')])->orderBy('position')->get() : collect(),
        ])->title(__('Initial assessment'));
    }
}
