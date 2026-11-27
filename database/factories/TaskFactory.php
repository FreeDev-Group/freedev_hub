<?php

namespace Database\Factories;

use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Task>
 */
class TaskFactory extends Factory
{
    public function definition(): array
    {
        return [
            'project_id' => Project::factory(),
            'title' => fake()->sentence(4),
            'status' => WorkStatus::Assigned,
            'priority' => TaskPriority::Medium,
            'position' => fake()->numberBetween(1, 100),
        ];
    }

    public function assignedTo(User $user): static
    {
        return $this->afterCreating(fn (Task $task) => $task->assignees()->attach($user->id));
    }

    public function status(WorkStatus $status): static
    {
        return $this->state(fn () => ['status' => $status]);
    }
}
