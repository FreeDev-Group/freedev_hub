<?php

namespace Database\Seeders;

use App\Enums\CohortStatus;
use App\Enums\GoalStatus;
use App\Models\Cohort;
use App\Models\DevelopmentGoal;
use App\Models\Mentorship;
use App\Models\User;
use App\Models\WeeklyReport;
use Illuminate\Database\Seeder;

/**
 * Local demo data. All passwords are "password".
 */
class DemoUserSeeder extends Seeder
{
    public function run(): void
    {
        $spring = Cohort::factory()->create(['name' => 'Spring 2026', 'status' => CohortStatus::Completed, 'starts_on' => '2026-03-02', 'ends_on' => '2026-08-28']);
        $autumn = Cohort::factory()->create(['name' => 'Autumn 2026', 'status' => CohortStatus::Active, 'starts_on' => '2026-09-07', 'ends_on' => '2027-02-26']);
        Cohort::factory()->create(['name' => 'Spring 2027', 'status' => CohortStatus::Planned, 'starts_on' => '2027-03-01', 'ends_on' => '2027-08-27']);

        $admin = User::factory()->admin()->create(['name' => 'Amara Diallo', 'email' => 'admin@freedev.test']);

        $julien = User::factory()->mentor()->create(['name' => 'Julien Mercier', 'email' => 'mentor@freedev.test']);
        $fatou = User::factory()->mentor()->create(['name' => 'Fatou Ndiaye', 'email' => 'mentor2@freedev.test']);

        $kevin = User::factory()->mentee()->create(['name' => 'Kevin Mukendi', 'email' => 'mentee@freedev.test', 'cohort_id' => $autumn->id]);
        $others = User::factory()->mentee()->count(5)->create(['cohort_id' => $autumn->id]);
        User::factory()->mentee()->create(['cohort_id' => $autumn->id]); // awaiting a mentor
        User::factory()->mentee()->inactive()->create(['cohort_id' => $spring->id]);

        // Kevin was first mentored by Fatou, then reassigned to Julien.
        Mentorship::factory()->create([
            'mentor_id' => $fatou->id, 'mentee_id' => $kevin->id, 'assigned_by' => $admin->id,
            'started_at' => now()->subWeeks(10), 'ended_at' => now()->subWeeks(6),
            'ended_by' => $admin->id, 'end_reason' => 'Reassigned to Julien Mercier',
        ]);
        Mentorship::factory()->create(['mentor_id' => $julien->id, 'mentee_id' => $kevin->id, 'assigned_by' => $admin->id, 'started_at' => now()->subWeeks(6)]);

        foreach ($others as $i => $mentee) {
            Mentorship::factory()->create([
                'mentor_id' => ($i % 2 ? $fatou : $julien)->id,
                'mentee_id' => $mentee->id,
                'assigned_by' => $admin->id,
                'started_at' => now()->subWeeks(5),
            ]);
        }

        DevelopmentGoal::factory()->create(['mentee_id' => $kevin->id, 'created_by' => $julien->id, 'title' => 'Write feature tests for every new endpoint', 'status' => GoalStatus::InProgress, 'due_on' => now()->addWeeks(2)]);
        DevelopmentGoal::factory()->create(['mentee_id' => $kevin->id, 'created_by' => $julien->id, 'title' => 'Present a technical topic to the cohort', 'status' => GoalStatus::Open, 'due_on' => now()->addWeeks(5)]);
        DevelopmentGoal::factory()->create(['mentee_id' => $kevin->id, 'created_by' => $fatou->id, 'title' => 'Set up a local Laravel environment', 'status' => GoalStatus::Achieved, 'due_on' => now()->subWeeks(8), 'achieved_at' => now()->subWeeks(9)]);

        WeeklyReport::factory()->weeksAgo(2)->reviewedBy($julien, 'Solid week. Next, focus on test coverage for the API.')->create(['mentee_id' => $kevin->id]);
        WeeklyReport::factory()->weeksAgo(1)->create([
            'mentee_id' => $kevin->id,
            'accomplishments' => "Finished the user listing with search and filters.\nPaired with Fatou on a Livewire bug.",
            'next_steps' => 'Add pagination tests.',
            'blockers' => 'Unsure how to test Livewire modals.',
        ]);
    }
}
