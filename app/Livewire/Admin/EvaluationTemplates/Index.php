<?php

namespace App\Livewire\Admin\EvaluationTemplates;

use App\Actions\Evaluations\ArchiveEvaluationTemplate;
use App\Actions\Evaluations\DeleteEvaluationTemplate;
use App\Actions\Evaluations\SaveEvaluationTemplate;
use App\Models\EvaluationTemplate;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;

class Index extends Component
{
    #[Url(except: false)]
    public bool $showArchived = false;

    public ?int $editingId = null;

    public ?int $deletingId = null;

    public string $name = '';

    public string $description = '';

    public bool $is_default = false;

    /** @var list<array{name: string, description: string, weight: int|string}> */
    public array $criteria = [];

    public function mount(): void
    {
        $this->authorize('manage', EvaluationTemplate::class);
    }

    public function create(): void
    {
        $this->authorize('manage', EvaluationTemplate::class);
        $this->resetForm();
        $this->criteria = collect(EvaluationTemplate::DEFAULT_CRITERIA)
            ->map(fn ($weight, $name) => ['name' => __($name), 'description' => '', 'weight' => $weight])
            ->values()->all();
        Flux::modal('template-form')->show();
    }

    public function edit(int $id): void
    {
        $this->authorize('manage', EvaluationTemplate::class);
        $template = EvaluationTemplate::with('criteria')->findOrFail($id);
        $this->resetForm();

        $this->editingId = $template->id;
        $this->name = $template->name;
        $this->description = (string) $template->description;
        $this->is_default = $template->is_default;
        $this->criteria = $template->criteria
            ->map(fn ($c) => ['name' => $c->name, 'description' => (string) $c->description, 'weight' => $c->weight])
            ->all();

        Flux::modal('template-form')->show();
    }

    public function addCriterion(): void
    {
        $this->criteria[] = ['name' => '', 'description' => '', 'weight' => 5];
    }

    public function removeCriterion(int $index): void
    {
        unset($this->criteria[$index]);
        $this->criteria = array_values($this->criteria);
    }

    public function save(SaveEvaluationTemplate $action): void
    {
        $this->authorize('manage', EvaluationTemplate::class);
        $this->resetErrorBag();

        $template = $this->editingId ? EvaluationTemplate::findOrFail($this->editingId) : null;

        $action->handle(Auth::user(), $template, [
            'name' => $this->name,
            'description' => $this->description,
            'is_default' => $this->is_default,
            'criteria' => $this->criteria,
        ]);

        Flux::modal('template-form')->close();
        Flux::toast($template ? __('Template updated.') : __('Template created.'), variant: 'success');
        $this->resetForm();
    }

    public function setArchived(int $id, bool $archived, ArchiveEvaluationTemplate $action): void
    {
        $this->authorize('manage', EvaluationTemplate::class);
        $this->resetErrorBag();

        $action->handle(EvaluationTemplate::findOrFail($id), $archived);
        Flux::toast($archived ? __('Template archived.') : __('Template restored.'), variant: 'success');
    }

    public function confirmDelete(int $id): void
    {
        $this->resetErrorBag();
        $this->deletingId = $id;
        Flux::modal('confirm-template-delete')->show();
    }

    public function delete(DeleteEvaluationTemplate $action): void
    {
        $this->authorize('manage', EvaluationTemplate::class);
        $this->resetErrorBag();

        Flux::modal('confirm-template-delete')->close();
        $action->handle(EvaluationTemplate::findOrFail($this->deletingId));

        Flux::toast(__('Template deleted.'), variant: 'success');
        $this->deletingId = null;
    }

    protected function resetForm(): void
    {
        $this->reset('editingId', 'name', 'description', 'is_default', 'criteria');
        $this->resetValidation();
    }

    public function render(): View
    {
        return view('livewire.admin.evaluation-templates.index', [
            'templates' => EvaluationTemplate::query()
                ->with('criteria')
                ->withCount('evaluations')
                ->when(! $this->showArchived, fn ($q) => $q->available())
                ->orderByDesc('is_default')
                ->orderBy('name')
                ->get(),
            'totalWeight' => array_sum(array_map(fn ($c) => (int) ($c['weight'] ?? 0), $this->criteria)),
            'deleting' => $this->deletingId ? EvaluationTemplate::find($this->deletingId) : null,
        ])->title(__('Evaluation templates'));
    }
}
