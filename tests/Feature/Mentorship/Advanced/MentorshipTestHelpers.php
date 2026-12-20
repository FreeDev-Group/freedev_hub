<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Models\Mentorship;
use App\Models\User;
use Database\Seeders\MentorshipReferenceSeeder;

trait MentorshipTestHelpers
{
    protected User $admin;

    protected User $mentor;

    protected User $mentee;

    protected function setUpMentorship(): void
    {
        $this->seed(MentorshipReferenceSeeder::class);
        $this->admin = User::factory()->admin()->create(['name' => 'Alan Admin']);
        $this->mentor = User::factory()->mentor()->create(['name' => 'Ada Mentor']);
        $this->mentee = User::factory()->mentee()->create(['name' => 'Mia Mentee']);
        $this->pair($this->mentor, $this->mentee);
    }

    protected function pair(User $mentor, User $mentee): Mentorship
    {
        return Mentorship::create(['mentor_id' => $mentor->id, 'mentee_id' => $mentee->id, 'started_at' => now()->subWeek()]);
    }

    /** Ends the mentee's active mentorship and assigns a new mentor. */
    protected function reassign(User $mentee, User $newMentor): void
    {
        Mentorship::where('mentee_id', $mentee->id)->whereNull('ended_at')->update(['ended_at' => now(), 'end_reason' => 'Reassigned']);
        $this->pair($newMentor, $mentee);
    }

    /** @return list<string> */
    protected function kinds(User $user): array
    {
        return $user->notifications()->get()->pluck('data.kind')->all();
    }

    protected function local(string $relative, string $time = '10:00'): string
    {
        return now()->modify($relative)->format('Y-m-d').'T'.$time;
    }
}
