<?php

namespace App\Livewire\Projects;

use App\Actions\Evaluations\CloseProject;
use App\Actions\Evaluations\StartProjectEvaluation;
use App\Enums\Permission;
use App\Enums\ProjectRole;
use App\Models\EvaluationTemplate;
use App\Models\Project;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Evaluations extends Component
{
    #[Locked]
    public Project $project;

    public string $template_id = '';

    public function mount(Project $project): void
    {
        $this->authorize('view', $project);
        $this->project = $project;
        $this->template_id = (string) EvaluationTemplate::available()->where('is_default', true)->value('id');
    }

    public function start(int $menteeId, StartProjectEvaluation $action): void
    {
        $this->authorize('evaluate', $this->project);
        $this->resetErrorBag();

        $mentee = $this->project->mentees()->findOrFail($menteeId);
        $evaluation = $action->handle(Auth::user(), $this->project, $mentee, EvaluationTemplate::find($this->template_id));

        $this->redirectRoute('evaluations.show', $evaluation, navigate: true);
    }

    public function close(CloseProject $action): void
    {
        $this->authorize('evaluate', $this->project);
        $this->resetErrorBag();

        Flux::modal('confirm-project-close')->close();
        $action->handle(Auth::user(), $this->project);
        $this->project->refresh();

        $this->dispatch('project-updated');
        Flux::toast(__('Project closed. Evaluations are final.'), variant: 'success');
    }

    public function render(): View
    {
        $user = Auth::user();
        $canEvaluate = $user->can('evaluate', $this->project);
        $seesAll = $canEvaluate || $user->can(Permission::ViewAllProjects->value);

        $this->project->load('closer:id,name');
        $evaluations = $this->project->evaluations()->with('publisher:id,name')->get()->keyBy('mentee_id');

        $rows = $this->project->memberships()
            ->where('role', ProjectRole::Member)
            ->with('user:id,name,email')
            ->get()
            ->map(fn ($m) => ['mentee' => $m->user, 'evaluation' => $evaluations->get($m->user_id)])
            ->when(! $seesAll, fn ($rows) => $rows->filter(fn ($r) => $r['mentee']->is($user) && $r['evaluation']?->isPublished()))
            ->sortBy(fn ($r) => $r['mentee']->name)
            ->values();

        return view('livewire.projects.evaluations', [
            'rows' => $rows,
            'canEvaluate' => $canEvaluate,
            'seesAll' => $seesAll,
            'publishedCount' => $evaluations->filter->isPublished()->count(),
            'menteeCount' => $seesAll ? $rows->count() : 0,
            'templates' => $canEvaluate ? EvaluationTemplate::available()->has('criteria')->orderByDesc('is_default')->orderBy('name')->get(['id', 'name']) : collect(),
        ]);
    }
}
