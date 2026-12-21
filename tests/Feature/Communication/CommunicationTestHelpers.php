<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\OpenDirectConversation;
use App\Actions\Communication\SendMessage;
use App\Enums\ProjectRole;
use App\Models\Cohort;
use App\Models\Conversation;
use App\Models\Mentorship;
use App\Models\Message;
use App\Models\Project;
use App\Models\User;
use App\Services\Communication\ChannelDirectory;

trait CommunicationTestHelpers
{
    protected User $admin;

    protected User $mentor;

    protected User $mentee;

    protected function setUpPeople(): void
    {
        $this->admin = User::factory()->admin()->create(['name' => 'Alan Admin']);
        $this->mentor = User::factory()->mentor()->create(['name' => 'Ada Mentor']);
        $this->mentee = User::factory()->mentee()->create(['name' => 'Mia Mentee']);
        $this->pair($this->mentor, $this->mentee);
    }

    protected function pair(User $mentor, User $mentee): Mentorship
    {
        return Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'started_at' => now()->subWeek()]);
    }

    protected function reassign(User $mentee, User $newMentor): void
    {
        Mentorship::where('mentee_id', $mentee->id)->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'Reassigned']);
        $this->pair($newMentor, $mentee);
    }

    protected function direct(User $from, User $to): Conversation
    {
        return app(OpenDirectConversation::class)->handle($from, $to);
    }

    protected function send(User $author, Conversation $conversation, string $body, array $options = []): Message
    {
        $this->travel(1)->seconds();

        return app(SendMessage::class)->handle($author, $conversation, $body, $options['reply'] ?? null, $options['files'] ?? [], $options['reference'] ?? null);
    }

    /** @param  array<int, array{0: User, 1: ProjectRole}>  $members */
    protected function project(array $members, array $attributes = []): Project
    {
        $project = Project::factory()->create($attributes);
        foreach ($members as [$user, $role]) {
            $project->memberships()->create(['user_id' => $user->id, 'role' => $role]);
        }

        return $project;
    }

    protected function projectChannel(Project $project, string $slug = 'general'): Conversation
    {
        app(ChannelDirectory::class)->ensureProject($project);

        return Conversation::where('project_id', $project->id)->where('slug', $slug)->firstOrFail();
    }

    protected function cohortChannel(Cohort $cohort, string $slug = 'general'): Conversation
    {
        app(ChannelDirectory::class)->ensureCohort($cohort);

        return Conversation::where('cohort_id', $cohort->id)->where('slug', $slug)->firstOrFail();
    }

    /** @return list<string> */
    protected function kinds(User $user): array
    {
        return $user->notifications()->get()->pluck('data.kind')->all();
    }
}
