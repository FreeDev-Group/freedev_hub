<?php

namespace App\Livewire\Mentees;

use App\Actions\Skills\AssessCompetency;
use App\Enums\CompetencyLevel;
use App\Models\SkillAssessment;
use App\Models\SkillCategory;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Competencies extends Component
{
    #[Locked]
    public User $mentee;

    public string $skill_id = '';

    public string $level = '';

    public string $comment = '';

    public string $evidence_url = '';

    public ?int $historySkillId = null;

    public function mount(User $mentee): void
    {
        $this->authorize('viewMenteeProfile', $mentee);
        $this->mentee = $mentee;
    }

    public function assess(?int $skillId = null): void
    {
        $this->authorize('assessCompetencies', $this->mentee);
        $this->resetValidation();
        $this->reset('level', 'comment', 'evidence_url');
        $this->skill_id = (string) $skillId;
        Flux::modal('assess-skill')->show();
    }

    public function save(AssessCompetency $action): void
    {
        $this->authorize('assessCompetencies', $this->mentee);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $this->mentee, [
            'skill_id' => $this->skill_id === '' ? null : (int) $this->skill_id,
            'level' => $this->level === '' ? null : (int) $this->level,
            'comment' => $this->comment,
            'evidence_url' => $this->evidence_url,
        ]);

        Flux::modal('assess-skill')->close();
        Flux::toast(__('Assessment recorded.'), variant: 'success');
    }

    public function showHistory(int $skillId): void
    {
        $this->historySkillId = $skillId;
        Flux::modal('skill-history')->show();
    }

    public function render(): View
    {
        $latestIds = SkillAssessment::selectRaw('max(id)')
            ->where('mentee_id', $this->mentee->id)
            ->groupBy('skill_id');

        $current = SkillAssessment::whereIn('id', $latestIds)
            ->with(['skill.category', 'assessor'])
            ->get()
            ->sortBy(fn ($a) => sprintf('%05d|%05d|%s', $a->skill->category->position, $a->skill->skill_category_id, $a->skill->name))
            ->groupBy(fn ($a) => $a->skill->category->name);

        return view('livewire.mentees.competencies', [
            'current' => $current,
            'canAssess' => Auth::user()->can('assessCompetencies', $this->mentee),
            'categories' => SkillCategory::with(['skills' => fn ($q) => $q->available()->orderBy('name')])->orderBy('position')->get(),
            'levels' => CompetencyLevel::cases(),
            'history' => $this->historySkillId
                ? $this->mentee->skillAssessments()->where('skill_id', $this->historySkillId)->with(['assessor', 'skill'])->latest('assessed_at')->latest('id')->get()
                : collect(),
        ]);
    }
}
