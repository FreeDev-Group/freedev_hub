<?php

namespace Database\Factories;

use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    public function definition(): array
    {
        return [
            'name' => fake()->unique()->words(3, true),
            'description' => fake()->optional()->sentence(),
            'status' => ProjectStatus::Active,
            'starts_on' => now()->subWeeks(2),
            'due_on' => now()->addWeeks(6),
        ];
    }

    /**
     * Adds a lead mentor (created when none is given).
     */
    public function withLead(?User $lead = null): static
    {
        return $this->afterCreating(function (Project $project) use ($lead) {
            $lead ??= User::factory()->mentor()->create();
            $project->memberships()->create(['user_id' => $lead->id, 'role' => ProjectRole::Lead]);
            $project->forceFill(['created_by' => $project->created_by ?? $lead->id])->save();
        });
    }

    /**
     * @param  iterable<User>|null  $mentees
     */
    public function withMentees(?iterable $mentees = null, int $count = 1): static
    {
        return $this->afterCreating(function (Project $project) use ($mentees, $count) {
            foreach ($mentees ?? User::factory()->mentee()->count($count)->create() as $mentee) {
                $project->memberships()->create(['user_id' => $mentee->id, 'role' => ProjectRole::Member]);
            }
        });
    }
}
