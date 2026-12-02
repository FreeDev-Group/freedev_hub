<?php

namespace Tests\Feature\Admin;

use App\Enums\Role;
use App\Jobs\SendUserInvitation;
use App\Livewire\Admin\Users\Form;
use App\Livewire\Admin\Users\Index;
use App\Models\Cohort;
use App\Models\Mentorship;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use Tests\TestCase;

class UserManagementTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    public function test_only_admins_can_access_user_management(): void
    {
        $this->actingAs($this->admin)->get(route('admin.users.index'))->assertOk();
        $this->actingAs($this->admin)->get(route('admin.users.create'))->assertOk();

        foreach ([User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $user) {
            $this->actingAs($user)->get(route('admin.users.index'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.users.create'))->assertForbidden();
            $this->actingAs($user)->get(route('admin.users.edit', $this->admin))->assertForbidden();
        }
    }

    public function test_users_can_be_searched_and_filtered(): void
    {
        User::factory()->mentor()->create(['name' => 'Ada Mentor', 'email' => 'mentor1@example.test']);
        User::factory()->mentee()->create(['name' => 'Bob Mentee', 'email' => 'mentee1@example.test']);
        User::factory()->mentee()->inactive()->create(['name' => 'Carl Inactive', 'email' => 'mentee2@example.test']);

        Livewire::actingAs($this->admin)->test(Index::class)
            ->set('search', 'Ada')->assertSee('Ada Mentor')->assertDontSee('Bob Mentee')
            ->set('search', '')->set('role', 'mentee')->assertSee('Bob Mentee')->assertDontSee('Ada Mentor')
            ->set('status', 'inactive')->assertSee('Carl Inactive')->assertDontSee('Bob Mentee');
    }

    public function test_admin_creates_a_pending_user_who_is_invited(): void
    {
        Queue::fake();
        $cohort = Cohort::factory()->create();

        Livewire::actingAs($this->admin)->test(Form::class)
            ->set('name', 'New Mentee')
            ->set('email', 'new@example.com')
            ->set('role', 'mentee')
            ->set('cohort_id', (string) $cohort->id)
            ->call('save')
            ->assertHasNoErrors()
            ->assertRedirect(route('admin.users.index'));

        $user = User::where('email', 'new@example.com')->firstOrFail();
        $this->assertSame(Role::Mentee, $user->primaryRole());
        $this->assertSame($cohort->id, $user->cohort_id);
        $this->assertTrue($user->isPendingActivation());
        Queue::assertPushed(SendUserInvitation::class, fn ($job) => $job->user->is($user));
    }

    public function test_create_validates_unique_email_and_role(): void
    {
        Livewire::actingAs($this->admin)->test(Form::class)
            ->set('name', 'Dup')
            ->set('email', $this->admin->email)
            ->set('role', 'superuser')
            ->call('save')
            ->assertHasErrors(['email', 'role']);
    }

    public function test_admin_updates_user_role(): void
    {
        $user = User::factory()->mentee()->create();

        Livewire::actingAs($this->admin)->test(Form::class, ['user' => $user])
            ->set('role', 'mentor')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(Role::Mentor, $user->fresh()->primaryRole());
        $this->assertCount(1, $user->fresh()->roles);
    }

    public function test_admin_cannot_remove_own_admin_role(): void
    {
        Livewire::actingAs($this->admin)->test(Form::class, ['user' => $this->admin])
            ->set('role', 'mentor')
            ->call('save')
            ->assertHasErrors('role');

        $this->assertSame(Role::Admin, $this->admin->fresh()->primaryRole());
    }

    public function test_role_cannot_change_while_mentorship_is_active(): void
    {
        $mentorship = Mentorship::factory()->create();

        Livewire::actingAs($this->admin)->test(Form::class, ['user' => $mentorship->mentor])
            ->set('role', 'mentee')
            ->call('save')
            ->assertHasErrors('role');
    }

    public function test_admin_deactivates_and_reactivates_user(): void
    {
        $user = User::factory()->mentee()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('confirmDeactivation', $user->id)
            ->call('deactivate')
            ->assertHasNoErrors();
        $this->assertFalse($user->fresh()->is_active);

        Livewire::actingAs($this->admin)->test(Index::class)->call('reactivate', $user->id);
        $this->assertTrue($user->fresh()->is_active);
    }

    public function test_admin_cannot_deactivate_self(): void
    {
        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('confirmDeactivation', $this->admin->id)
            ->call('deactivate')
            ->assertForbidden();

        $this->assertTrue($this->admin->fresh()->is_active);
    }

    public function test_users_with_active_mentorships_cannot_be_deactivated(): void
    {
        $mentorship = Mentorship::factory()->create();

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('confirmDeactivation', $mentorship->mentee_id)
            ->call('deactivate')
            ->assertHasErrors('user');

        $this->assertTrue($mentorship->mentee->fresh()->is_active);
    }
}
