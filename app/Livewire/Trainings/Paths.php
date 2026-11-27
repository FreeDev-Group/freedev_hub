<?php

namespace App\Livewire\Trainings;

use App\Actions\Training\SaveLearningPath;
use App\Models\LearningPath;
use App\Models\Training;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Paths extends Component
{
    public ?int $editingId = null;

    public string $name = '';

    public string $description = '';

    /** @var list<int> Ordered training ids. */
    public array $steps = [];

    public string $addTrainingId = '';

    public function mount(): void
    {
        $this->authorize('manage', Training::class);
    }

    public function edit(?int $id = null): void
    {
        $this->authorize('manage', Training::class);
        $this->resetValidation();
        $path = $id ? LearningPath::with('trainings')->findOrFail($id) : null;

        $this->editingId = $path?->id;
        $this->name = (string) $path?->name;
        $this->description = (string) $path?->description;
        $this->steps = $path ? $path->trainings->pluck('id')->all() : [];
        $this->addTrainingId = '';

        Flux::modal('path-form')->show();
    }

    public function addStep(): void
    {
        $id = (int) $this->addTrainingId;

        if ($id && ! in_array($id, $this->steps, true) && Training::available()->whereKey($id)->exists()) {
            $this->steps[] = $id;
        }

        $this->addTrainingId = '';
    }

    public function moveStep(int $index, int $direction): void
    {
        $target = $index + $direction;

        if (isset($this->steps[$index], $this->steps[$target])) {
            [$this->steps[$index], $this->steps[$target]] = [$this->steps[$target], $this->steps[$index]];
        }
    }

    public function removeStep(int $index): void
    {
        unset($this->steps[$index]);
        $this->steps = array_values($this->steps);
    }

    public function save(SaveLearningPath $action): void
    {
        $this->authorize('manage', Training::class);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $this->editingId ? LearningPath::findOrFail($this->editingId) : null, [
            'name' => $this->name,
            'description' => $this->description,
            'training_ids' => $this->steps,
        ]);

        Flux::modal('path-form')->close();
        Flux::toast(__('Learning path saved.'), variant: 'success');
    }

    public function render(): View
    {
        $available = Training::available()->orderBy('title')->get(['id', 'title', 'estimated_hours']);

        return view('livewire.trainings.paths', [
            'paths' => LearningPath::with('trainings:id,title,estimated_hours,archived_at')->orderBy('name')->get(),
            'available' => $available,
            'stepTrainings' => Training::whereIn('id', $this->steps)->get(['id', 'title'])->keyBy('id'),
        ])->title(__('Learning paths'));
    }
}
