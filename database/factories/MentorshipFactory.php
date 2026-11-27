<?php

namespace Database\Factories;

use App\Models\Mentorship;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Mentorship>
 */
class MentorshipFactory extends Factory
{
    public function definition(): array
    {
        return [
            'mentor_id' => User::factory()->mentor(),
            'mentee_id' => User::factory()->mentee(),
            'started_at' => now()->subWeeks(4),
        ];
    }

    public function ended(string $reason = 'Programme completed'): static
    {
        return $this->state(fn () => ['ended_at' => now()->subDay(), 'end_reason' => $reason]);
    }
}
