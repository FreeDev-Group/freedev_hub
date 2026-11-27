<?php

namespace Database\Factories;

use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<WeeklyReport>
 */
class WeeklyReportFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mentee_id' => User::factory()->mentee(),
            'week_start' => now()->startOfWeek(CarbonInterface::MONDAY)->toDateString(),
            'accomplishments' => fake()->paragraph(),
            'next_steps' => fake()->sentence(),
            'blockers' => null,
        ];
    }

    public function weeksAgo(int $weeks): static
    {
        return $this->state(fn () => ['week_start' => now()->startOfWeek(CarbonInterface::MONDAY)->subWeeks($weeks)->toDateString()]);
    }

    public function reviewedBy(User $mentor, string $feedback = 'Good progress, keep it up.'): static
    {
        return $this->state(fn () => [
            'mentor_feedback' => $feedback,
            'reviewed_by' => $mentor->id,
            'reviewed_at' => now(),
        ]);
    }
}
