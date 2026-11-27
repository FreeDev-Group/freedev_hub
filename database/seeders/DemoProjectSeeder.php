<?php

namespace Database\Seeders;

use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Enums\TaskPriority;
use App\Enums\WorkStatus;
use App\Models\Project;
use App\Models\Skill;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Seeder;

class DemoProjectSeeder extends Seeder
{
    public function run(): void
    {
        $julien = User::where('email', 'mentor@freedev.test')->first();
        $fatou = User::where('email', 'mentor2@freedev.test')->first();
        $kevin = User::where('email', 'mentee@freedev.test')->first();
        $teammates = $julien->mentorMentorships()->active()->where('mentee_id', '!=', $kevin->id)->with('mentee')->get()->pluck('mentee')->take(2);

        $site = Project::create([
            'name' => 'Community website',
            'description' => 'Public website for the FreeDev community: events, members and blog.',
            'status' => ProjectStatus::Active, 'starts_on' => now()->subWeeks(3), 'due_on' => now()->addWeeks(5),
            'created_by' => $julien->id,
        ]);
        $site->memberships()->create(['user_id' => $julien->id, 'role' => ProjectRole::Lead, 'added_by' => $julien->id]);
        foreach ($teammates->prepend($kevin) as $mentee) {
            $site->memberships()->create(['user_id' => $mentee->id, 'role' => ProjectRole::Member, 'added_by' => $julien->id]);
        }
        $site->repositories()->create(['full_name' => 'freedev/community-website']);

        $mvp = $site->milestones()->create(['title' => 'MVP', 'due_on' => now()->addWeeks(2)]);
        $launch = $site->milestones()->create(['title' => 'Public launch', 'due_on' => now()->addWeeks(5)]);

        $skill = fn (string $name) => Skill::where('name', $name)->value('id');
        $tasks = [
            ['Set up the Laravel project and CI', WorkStatus::InProgress, TaskPriority::High, $mvp, [$kevin], ['Laravel'], -1],
            ['Design the events data model', WorkStatus::InProgress, TaskPriority::Medium, $mvp, [$teammates->get(1) ?? $kevin], ['Data modelling', 'SQL'], 4],
            ['Build the events listing page', WorkStatus::Assigned, TaskPriority::Medium, $mvp, [$kevin], ['Livewire', 'Tailwind CSS'], 8],
            ['Write feature tests for events', WorkStatus::Assigned, TaskPriority::High, $mvp, [$kevin], ['Automated testing'], 10],
            ['Member profile pages', WorkStatus::Assigned, TaskPriority::Low, $launch, [$teammates->get(2) ?? $kevin], ['Laravel'], 20],
            ['Accessibility review', WorkStatus::Assigned, TaskPriority::Medium, $launch, [], ['HTML and accessibility'], 30],
        ];

        foreach ($tasks as $i => [$title, $status, $priority, $milestone, $assignees, $skills, $dueInDays]) {
            $task = Task::create([
                'project_id' => $site->id, 'milestone_id' => $milestone->id, 'title' => $title,
                'status' => $status, 'priority' => $priority, 'position' => $i + 1,
                'due_on' => now()->addDays($dueInDays), 'created_by' => $julien->id,
                'started_at' => $status === WorkStatus::InProgress ? now()->subDays(3) : null,
            ]);
            $task->assignees()->sync(collect($assignees)->filter()->mapWithKeys(fn ($u) => [$u->id => ['assigned_by' => $julien->id]]));
            $task->skills()->sync(collect($skills)->map($skill)->filter());
        }

        $ci = $site->tasks()->where('title', 'like', 'Set up%')->first();
        $ci->update(['blocked_reason' => 'GitHub Actions secrets are not configured on the repository.', 'blocked_at' => now()->subDay()]);
        $ci->comments()->create(['user_id' => $kevin->id, 'body' => 'Pipeline runs locally; waiting for access to repository secrets.']);
        $ci->comments()->create(['user_id' => $julien->id, 'body' => 'I will add the secrets today. Meanwhile, start on the listing page.']);

        $api = Project::create([
            'name' => 'Mentorship API', 'description' => 'REST API exposing mentorship data to partner tools.',
            'status' => ProjectStatus::Planning, 'due_on' => now()->addWeeks(10), 'created_by' => $fatou->id,
        ]);
        $api->memberships()->create(['user_id' => $fatou->id, 'role' => ProjectRole::Lead, 'added_by' => $fatou->id]);
    }
}
