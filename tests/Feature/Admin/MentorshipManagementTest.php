<?php

namespace Tests\Feature\Admin;

use App\Livewire\Admin\Mentorships\Index;
use App\Models\Mentorship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MentorshipManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_admins_can_manage_mentorships(): void
    {
        $this->actingAs($this->admin)->get(route('admin.mentorships.index'))->assertOk();
        $this->actingAs(User::factory()->mentor()->create())->get(route('admin.mentorships.index'))->assertForbidden();
        $this->actingAs(User::factory()->mentee()->create())->get(route('admin.mentorships.index'))->assertForbidden();
    }

    public function test_admin_assigns_mentor(): void
    {
        $mentor = User::factory()->mentor()->create();
        $mentee = User::factory()->mentee()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('openAssign', $mentee->id)
            ->set('mentor_id', (string) $mentor->id)
            ->call('assign')
            ->assertHasNoErrors();

        $mentorship = $mentee->activeMentorship()->firstOrFail();
        $this->assertSame($mentor->id, $mentorship->mentor_id);
        $this->assertSame($this->admin->id, $mentorship->assigned_by);
        $this->assertTrue($mentor->isMentorOf($mentee));
    }

    public function test_reassignment_ends_previous_mentorship_and_keeps_history(): void
    {
        $previous = Mentorship::factory()->create();
        $newMentor = User::factory()->mentor()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->set('mentee_id', (string) $previous->mentee_id)
            ->set('mentor_id', (string) $newMentor->id)
            ->call('assign')
            ->assertHasNoErrors();

        $previous->refresh();
        $this->assertNotNull($previous->ended_at);
        $this->assertSame($this->admin->id, $previous->ended_by);
        $this->assertSame(1, Mentorship::active()->where('mentee_id', $previous->mentee_id)->count());
        $this->assertSame(2, Mentorship::where('mentee_id', $previous->mentee_id)->count());
    }

    public function test_assigning_the_current_mentor_again_is_rejected(): void
    {
        $mentorship = Mentorship::factory()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->set('mentee_id', (string) $mentorship->mentee_id)
            ->set('mentor_id', (string) $mentorship->mentor_id)
            ->call('assign')
            ->assertHasErrors('mentor_id');

        $this->assertSame(1, Mentorship::count());
    }

    public function test_roles_and_status_are_enforced_on_assignment(): void
    {
        $mentee = User::factory()->mentee()->create();
        $notMentor = User::factory()->mentee()->create();
        $inactiveMentor = User::factory()->mentor()->inactive()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->set('mentee_id', (string) $mentee->id)
            ->set('mentor_id', (string) $notMentor->id)
            ->call('assign')
            ->assertHasErrors('mentor_id')
            ->set('mentor_id', (string) $inactiveMentor->id)
            ->call('assign')
            ->assertHasErrors('mentor_id');

        $this->assertSame(0, Mentorship::count());
    }

    public function test_ending_requires_a_reason_and_is_recorded(): void
    {
        $mentorship = Mentorship::factory()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('confirmEnd', $mentorship->id)
            ->call('end')
            ->assertHasErrors('reason')
            ->set('reason', 'Programme completed')
            ->call('end')
            ->assertHasNoErrors();

        $mentorship->refresh();
        $this->assertFalse($mentorship->isActive());
        $this->assertSame('Programme completed', $mentorship->end_reason);
    }

    public function test_history_tab_lists_ended_mentorships(): void
    {
        $ended = Mentorship::factory()->ended('Moved to another track')->create();
        $active = Mentorship::factory()->create();

        $ids = fn ($mentorships) => $mentorships->pluck('id')->all();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->assertViewHas('mentorships', fn ($m) => $ids($m) === [$active->id])
            ->set('tab', 'history')
            ->assertViewHas('mentorships', fn ($m) => $ids($m) === [$ended->id])
            ->assertSee('Moved to another track');
    }
}
