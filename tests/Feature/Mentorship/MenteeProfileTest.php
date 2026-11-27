<?php

namespace Tests\Feature\Mentorship;

use App\Enums\GoalStatus;
use App\Livewire\Mentees\Show;
use App\Models\DevelopmentGoal;
use App\Models\Mentorship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class MenteeProfileTest extends TestCase
{
    use RefreshDatabase;

    public function test_mentor_lists_only_own_active_mentees(): void
    {
        $mine = Mentorship::factory()->create();
        $other = Mentorship::factory()->create();
        $ended = Mentorship::factory()->ended()->create(['mentor_id' => $mine->mentor_id]);

        $this->actingAs($mine->mentor)->get(route('mentees.index'))
            ->assertOk()
            ->assertSee($mine->mentee->name)
            ->assertDontSee($other->mentee->name)
            ->assertDontSee($ended->mentee->name);
    }

    public function test_mentees_and_admins_cannot_open_mentor_list(): void
    {
        $this->actingAs(User::factory()->mentee()->create())->get(route('mentees.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('mentees.index'))->assertForbidden();
    }

    public function test_profile_access_is_restricted(): void
    {
        $mentorship = Mentorship::factory()->create();
        $mentee = $mentorship->mentee;
        $url = route('mentees.show', $mentee);

        $this->actingAs($mentorship->mentor)->get($url)->assertOk();
        $this->actingAs($mentee)->get($url)->assertOk();
        $this->actingAs(User::factory()->admin()->create())->get($url)->assertOk();

        $this->actingAs(User::factory()->mentor()->create())->get($url)->assertForbidden();
        $this->actingAs(User::factory()->mentee()->create())->get($url)->assertForbidden();
    }

    public function test_former_mentor_loses_access(): void
    {
        $mentorship = Mentorship::factory()->ended()->create();

        $this->actingAs($mentorship->mentor)->get(route('mentees.show', $mentorship->mentee))->assertForbidden();
    }

    public function test_non_mentee_profiles_are_not_exposed(): void
    {
        $mentor = User::factory()->mentor()->create();

        $this->actingAs(User::factory()->admin()->create())->get(route('mentees.show', $mentor))->assertForbidden();
    }

    public function test_mentor_adds_and_completes_goals(): void
    {
        $mentorship = Mentorship::factory()->create();

        Livewire::actingAs($mentorship->mentor)->test(Show::class, ['mentee' => $mentorship->mentee])
            ->call('createGoal')
            ->set('title', 'Ship a feature end to end')
            ->set('due_on', now()->addWeek()->toDateString())
            ->call('saveGoal')
            ->assertHasNoErrors();

        $goal = DevelopmentGoal::firstOrFail();
        $this->assertSame($mentorship->mentor_id, $goal->created_by);
        $this->assertNull($goal->achieved_at);

        Livewire::actingAs($mentorship->mentor)->test(Show::class, ['mentee' => $mentorship->mentee])
            ->call('editGoal', $goal->id)
            ->set('goalStatus', GoalStatus::Achieved->value)
            ->call('saveGoal')
            ->assertHasNoErrors();

        $this->assertNotNull($goal->fresh()->achieved_at);
    }

    public function test_mentee_and_admin_cannot_manage_goals(): void
    {
        $mentorship = Mentorship::factory()->create();
        $goal = DevelopmentGoal::factory()->create(['mentee_id' => $mentorship->mentee_id]);

        foreach ([$mentorship->mentee, User::factory()->admin()->create()] as $user) {
            Livewire::actingAs($user)->test(Show::class, ['mentee' => $mentorship->mentee])
                ->call('createGoal')->assertForbidden();
            Livewire::actingAs($user)->test(Show::class, ['mentee' => $mentorship->mentee])
                ->call('editGoal', $goal->id)->assertForbidden();
        }
    }

    public function test_profile_shows_assignment_history(): void
    {
        $old = Mentorship::factory()->ended('Reassigned')->create();
        $current = Mentorship::factory()->create(['mentee_id' => $old->mentee_id]);

        $this->actingAs($current->mentor)->get(route('mentees.show', $old->mentee))
            ->assertSee($old->mentor->name)
            ->assertSee('Reassigned');
    }
}
