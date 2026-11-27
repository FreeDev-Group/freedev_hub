<?php

namespace Database\Factories;

use App\Enums\WorkStatus;
use App\Models\Training;
use App\Models\TrainingAssignment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TrainingAssignment>
 */
class TrainingAssignmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'training_id' => Training::factory(),
            'mentee_id' => User::factory()->mentee(),
            'status' => WorkStatus::Assigned,
            'due_on' => now()->addWeeks(2),
        ];
    }
}
