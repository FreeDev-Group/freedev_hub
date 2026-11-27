<?php

namespace Database\Factories;

use App\Models\SkillCategory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SkillCategory>
 */
class SkillCategoryFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->randomElement(['Backend', 'Frontend', 'DevOps', 'Testing', 'Databases', 'Soft skills', 'Security', 'Architecture']).' '.fake()->unique()->numberBetween(1, 9999),
            'position' => fake()->numberBetween(1, 50),
        ];
    }
}
