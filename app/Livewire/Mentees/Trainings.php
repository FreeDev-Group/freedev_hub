<?php

namespace App\Livewire\Mentees;

use App\Actions\Training\AssignTraining;
use App\Enums\Feature;
use App\Models\LearningPath;
use App\Models\Training;
use App\Models\User;
use App\Services\System\Features;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Trainings extends Component
{
    #[Locked]
    public User $mentee;

    /** Selected item, "training:ID" or "path:ID". */
    public string $item = '';

    public string $due_on = '';

    public function mount(User $mentee): void
    {
        $this->authorize('viewMenteeProfile', $mentee);
        $this->mentee = $mentee;
    }

    public function openAssign(): void
    {
        $this->authorize('assignTraining', $this->mentee);
        $this->resetValidation();
        $this->reset('item', 'due_on');
        Flux::modal('assign-training')->show();
    }

    public function assign(AssignTraining $action): void
    {
        $this->authorize('assignTraining', $this->mentee);
        $this->resetErrorBag();

        [$kind, $id] = array_pad(explode(':', $this->item, 2), 2, null);
        $model = match ($kind) {
            'training' => Training::find($id),
            'path' => LearningPath::find($id),
            default => null,
        } ?? throw ValidationException::withMessages(['item' => __('Select a training or learning path.')]);

        $created = $action->handle(Auth::user(), $this->mentee, $model, $this->due_on ?: null);

        Flux::modal('assign-training')->close();
        Flux::toast(
            $created->isEmpty()
                ? __('Already assigned — nothing new to add.')
                : trans_choice(':count training assigned.|:count trainings assigned.', $created->count()),
            variant: $created->isEmpty() ? 'warning' : 'success',
        );
    }

    public function render(): View
    {
        return view('livewire.mentees.trainings', [
            'assignments' => $this->mentee->trainingAssignments()
                ->with(['training', 'learningPath', 'latestSubmission'])
                ->orderByRaw("case status when 'validated' then 1 else 0 end")
                ->orderByRaw('due_on is null')
                ->orderBy('due_on')
                ->get(),
            'canAssign' => Auth::user()->can('assignTraining', $this->mentee),
            'trainings' => Training::available()->orderBy('title')->get(['id', 'title']),
            'paths' => app(Features::class)->enabled(Feature::LearningPaths)
                ? LearningPath::withCount('trainings')->orderBy('name')->get(['id', 'name'])
                : collect(),
        ]);
    }
}
