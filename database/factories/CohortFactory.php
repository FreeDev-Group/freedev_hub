<?php

namespace Database\Factories;

use App\Enums\CohortStatus;
use App\Models\Cohort;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Cohort>
 */
class CohortFactory extends Factory
{
    public function definition(): array
    {
        $start = fake()->dateTimeBetween('-6 months', '+2 months');

        return [
            'name' => 'Cohort '.fake()->unique()->numerify('20##-##'),
            'description' => fake()->optional()->sentence(),
            'starts_on' => $start,
            'ends_on' => (clone $start)->modify('+6 months'),
            'status' => CohortStatus::Active,
        ];
    }
}
