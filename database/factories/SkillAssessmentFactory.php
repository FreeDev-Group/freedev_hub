<?php

namespace Database\Factories;

use App\Enums\CompetencyLevel;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<SkillAssessment>
 */
class SkillAssessmentFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mentee_id' => User::factory()->mentee(),
            'skill_id' => Skill::factory(),
            'assessor_id' => User::factory()->mentor(),
            'level' => fake()->randomElement(CompetencyLevel::cases()),
            'comment' => fake()->sentence(),
            'assessed_at' => now(),
        ];
    }
}
