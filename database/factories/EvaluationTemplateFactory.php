<?php

namespace Database\Factories;

use App\Models\EvaluationTemplate;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<EvaluationTemplate>
 */
class EvaluationTemplateFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->optional()->sentence(),
        ];
    }

    /**
     * Adds the programme's default criteria (weights total 100).
     */
    public function withDefaultCriteria(): static
    {
        return $this->afterCreating(function (EvaluationTemplate $template) {
            $position = 0;
            foreach (EvaluationTemplate::DEFAULT_CRITERIA as $name => $weight) {
                $template->criteria()->create(['name' => $name, 'weight' => $weight, 'position' => ++$position]);
            }
        });
    }

    public function default(): static
    {
        return $this->state(fn () => ['is_default' => true]);
    }

    public function archived(): static
    {
        return $this->state(fn () => ['archived_at' => now()]);
    }
}
