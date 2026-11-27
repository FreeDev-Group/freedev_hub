<?php

namespace App\Livewire\Evaluations;

use App\Actions\Evaluations\SaveProjectEvaluation;
use App\Models\ProjectEvaluation;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public ProjectEvaluation $evaluation;

    /** @var array<int, array{score: int|string|null, comment: string}> */
    public array $scores = [];

    public string $strengths = '';

    public string $weaknesses = '';

    public string $recommendations = '';

    public function mount(ProjectEvaluation $evaluation): void
    {
        $this->authorize('view', $evaluation);
        $this->evaluation = $evaluation;
        $this->fillForm();
    }

    public function saveDraft(SaveProjectEvaluation $action): void
    {
        $this->persist($action, false);
        Flux::toast(__('Draft saved.'), variant: 'success');
    }

    public function publish(SaveProjectEvaluation $action): void
    {
        Flux::modals()->close();
        $this->persist($action, true);
        Flux::toast(__('Evaluation published.'), variant: 'success');
    }

    protected function persist(SaveProjectEvaluation $action, bool $publish): void
    {
        $this->authorize('update', $this->evaluation);
        $this->resetErrorBag();

        $this->evaluation = $action->handle(Auth::user(), $this->evaluation, [
            'scores' => $this->scores,
            'strengths' => $this->strengths,
            'weaknesses' => $this->weaknesses,
            'recommendations' => $this->recommendations,
        ], $publish);

        $this->fillForm();
    }

    protected function fillForm(): void
    {
        $this->evaluation->load('scores');
        $this->scores = $this->evaluation->scores
            ->mapWithKeys(fn ($s) => [$s->id => ['score' => $s->score === null ? '' : (string) $s->score, 'comment' => (string) $s->comment]])
            ->all();
        $this->strengths = (string) $this->evaluation->strengths;
        $this->weaknesses = (string) $this->evaluation->weaknesses;
        $this->recommendations = (string) $this->evaluation->recommendations;
    }

    public function render(): View
    {
        $this->evaluation->load(['project', 'mentee.cohort', 'author:id,name', 'publisher:id,name', 'scores']);
        $canEdit = Auth::user()->can('update', $this->evaluation);

        $preview = $canEdit
            ? ProjectEvaluation::computeScore($this->evaluation->scores->map(fn ($s) => [
                'score' => is_numeric($this->scores[$s->id]['score'] ?? null) ? max(0, min(10, (int) $this->scores[$s->id]['score'])) : null,
                'weight' => $s->weight,
            ]))
            : $this->evaluation->final_score;

        return view('livewire.evaluations.show', [
            'canEdit' => $canEdit,
            'score' => $preview,
            'scoredCount' => collect($this->scores)->filter(fn ($s) => is_numeric($s['score'] ?? null))->count(),
        ])->title(__('Evaluation: :name', ['name' => $this->evaluation->mentee->name]));
    }
}
