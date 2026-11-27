<?php

namespace Database\Factories;

use App\Enums\GoalStatus;
use App\Models\DevelopmentGoal;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<DevelopmentGoal>
 */
class DevelopmentGoalFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mentee_id' => User::factory()->mentee(),
            'title' => fake()->randomElement([
                'Write feature tests for every new endpoint',
                'Lead one code review per week',
                'Ship a Livewire component end to end',
                'Document the deployment process',
                'Refactor a controller into actions',
            ]),
            'description' => fake()->optional()->sentence(),
            'due_on' => now()->addWeeks(fake()->numberBetween(1, 8)),
            'status' => GoalStatus::Open,
        ];
    }
}
