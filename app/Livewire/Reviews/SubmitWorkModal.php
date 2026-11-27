<?php

namespace App\Livewire\Reviews;

use App\Actions\Reviews\SubmitWork;
use App\Models\Contracts\Reviewable;
use App\Models\Task;
use App\Models\TrainingAssignment;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Submission form shared by tasks and training. Open with:
 * $dispatch('open-submission', { type: 'task', id: 1 })
 */
class SubmitWorkModal extends Component
{
    use WithFileUploads;

    #[Locked]
    public ?string $type = null;

    #[Locked]
    public ?int $workId = null;

    public string $note = '';

    /** @var list<string> */
    public array $links = [''];

    /** @var array<int, mixed> */
    public array $files = [];

    #[On('open-submission')]
    public function open(string $type, int $id): void
    {
        $work = $this->resolve($type, $id);
        $this->authorize('submit', $work);

        $this->type = $type;
        $this->workId = $id;
        $this->reset('note', 'files');
        $this->links = [''];
        $this->resetValidation();
        Flux::modal('submit-work')->show();
    }

    public function addLink(): void
    {
        if (count($this->links) < 10) {
            $this->links[] = '';
        }
    }

    public function removeLink(int $index): void
    {
        unset($this->links[$index]);
        $this->links = array_values($this->links) ?: [''];
    }

    public function removeFile(int $index): void
    {
        unset($this->files[$index]);
        $this->files = array_values($this->files);
    }

    public function submit(SubmitWork $action): void
    {
        $work = $this->resolve((string) $this->type, (int) $this->workId);
        $this->authorize('submit', $work);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $work, $this->note, $this->links, $this->files);

        Flux::modal('submit-work')->close();
        $this->dispatch('work-submitted');
        $this->dispatch('task-saved');
        Flux::toast(__('Submitted for review. It now appears in your mentor’s Review Center.'), variant: 'success');
    }

    /**
     * @return Model&Reviewable
     */
    protected function resolve(string $type, int $id): Reviewable
    {
        return match ($type) {
            'task' => Task::with(['project', 'assignees'])->findOrFail($id),
            'training_assignment' => TrainingAssignment::with(['training', 'mentee'])->findOrFail($id),
            default => abort(404),
        };
    }

    public function render(): View
    {
        $work = $this->type && $this->workId ? $this->resolve($this->type, $this->workId) : null;

        return view('livewire.reviews.submit-work-modal', [
            'work' => $work,
            'mimes' => SubmitWork::MIMES,
            'maxFiles' => SubmitWork::MAX_FILES,
        ]);
    }
}
