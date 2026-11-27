<?php

namespace Database\Factories;

use App\Enums\TrainingType;
use App\Models\Training;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Training>
 */
class TrainingFactory extends Factory
{
    public function definition(): array
    {
        return [
            'title' => fake()->unique()->catchPhrase(),
            'description' => fake()->optional()->paragraph(),
            'type' => TrainingType::Internal,
            'estimated_hours' => fake()->numberBetween(1, 20),
        ];
    }

    public function external(): static
    {
        return $this->state(fn () => ['type' => TrainingType::External, 'resource_url' => 'https://laravel.com/docs']);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()]);
    }
}
