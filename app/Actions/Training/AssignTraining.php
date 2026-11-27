<?php

namespace App\Actions\Training;

use App\Enums\Feature;
use App\Enums\Role;
use App\Enums\WorkStatus;
use App\Models\LearningPath;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\Notifier;
use App\Services\System\Features;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Assigns a training, or every training of a learning path, to a mentee.
 * Idempotent: trainings already assigned to the mentee are skipped.
 */
class AssignTraining
{
    /**
     * @return Collection<int, TrainingAssignment> newly created assignments
     */
    public function handle(User $assigner, User $mentee, Training|LearningPath $item, ?string $dueOn = null): Collection
    {
        if ($item instanceof LearningPath && ! app(Features::class)->enabled(Feature::LearningPaths)) {
            throw ValidationException::withMessages(['item' => __('Learning paths are disabled.')]);
        }

        Validator::make(['due_on' => $dueOn], ['due_on' => ['nullable', 'date', 'after_or_equal:today']])->validate();

        if (! $mentee->is_active || ! $mentee->hasRoleEnum(Role::Mentee)) {
            throw ValidationException::withMessages(['item' => __('Training can only be assigned to active mentees.')]);
        }

        $trainings = $item instanceof LearningPath
            ? $item->trainings()->available()->get()
            : collect($item->isArchived() ? [] : [$item]);

        if ($trainings->isEmpty()) {
            throw ValidationException::withMessages(['item' => __('There is no available training to assign.')]);
        }

        return DB::transaction(function () use ($assigner, $mentee, $item, $trainings, $dueOn) {
            $existing = $mentee->trainingAssignments()->whereIn('training_id', $trainings->pluck('id'))->pluck('training_id');

            $created = $trainings->reject(fn (Training $t) => $existing->contains($t->id))
                ->map(fn (Training $training) => TrainingAssignment::create([
                    'training_id' => $training->id,
                    'mentee_id' => $mentee->id,
                    'assigned_by' => $assigner->id,
                    'learning_path_id' => $item instanceof LearningPath ? $item->id : null,
                    'due_on' => $dueOn ?: null,
                    'status' => WorkStatus::Assigned,
                ]))
                ->values();

            app(Notifier::class)->trainingAssigned($mentee, $created, $assigner);

            return $created;
        });
    }
}
