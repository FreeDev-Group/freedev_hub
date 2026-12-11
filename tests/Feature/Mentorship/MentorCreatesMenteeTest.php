<?php

namespace Tests\Feature\Mentorship;

use App\Actions\Mentorship\CreateMentee;
use App\Actions\Users\ActivateAccount;
use App\Enums\AccountStatus;
use App\Enums\CohortStatus;
use App\Enums\NotificationType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Livewire\Admin\Users\Form;
use App\Livewire\Mentees\Index;
use App\Mail\UserInvitation;
use App\Models\AuditLog;
use App\Models\Cohort;
use App\Models\Mentorship;
use App\Models\User;
use App\Services\Notifier;
use App\Services\OperationalInbox;
use App\Services\System\SystemSettings;
use App\Support\QuickActions;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\RateLimiter;
use Livewire\Exceptions\PublicPropertyNotFoundException;
use Livewire\Features\SupportTesting\Testable;
use Livewire\Livewire;
use RuntimeException;
use Spatie\Permission\PermissionRegistrar;
use Tests\TestCase;

class MentorCreatesMenteeTest extends TestCase
{
    use RefreshDatabase;

    private User $mentor;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->mentor = User::factory()->mentor()->create(['name' => 'Ada Mentor']);
        $this->admin = User::factory()->admin()->create(['name' => 'Alan Admin']);
        RateLimiter::clear('mentee-create:'.$this->mentor->id);
    }

    private function configureSmtp(): void
    {
        app(SystemSettings::class)->update('mail', [
            'mail.enabled' => true, 'mail.host' => 'smtp.freedev.test', 'mail.port' => 587, 'mail.encryption' => 'none',
            'mail.username' => null, 'mail.password' => null,
            'mail.from_address' => 'hub@freedev.test', 'mail.from_name' => 'FreeDev Hub',
        ], null);
    }

    private function createViaUi(array $fields, ?User $as = null): Testable
    {
        $test = Livewire::actingAs($as ?? $this->mentor)->test(Index::class);

        foreach ($fields as $key => $value) {
            $test->set($key, $value);
        }

        return $test->call('createMentee');
    }

    private function kinds(User $user): array
    {
        return $user->notifications()->get()->map(fn ($n) => $n->data['kind'])->sort()->values()->all();
    }

    public function test_mentor_creates_and_invites_a_mentee_assigned_to_them(): void
    {
        Mail::fake();
        $this->configureSmtp();

        $this->createViaUi(['name' => 'Grace Mentee', 'email' => 'Grace@Example.test', 'locale' => 'fr'])->assertHasNoErrors();

        $mentee = User::where('email', 'grace@example.test')->firstOrFail();
        $this->assertTrue($mentee->hasRoleEnum(Role::Mentee));
        $this->assertCount(1, $mentee->getRoleNames());
        $this->assertSame('fr', $mentee->locale);
        $this->assertTrue($mentee->isPendingActivation());
        $this->assertTrue($this->mentor->isMentorOf($mentee));
        $this->assertSame(1, Mentorship::where('mentee_id', $mentee->id)->count());
        $this->assertSame($this->mentor->id, Mentorship::where('mentee_id', $mentee->id)->value('assigned_by'));

        // Invitation sent once the transaction committed; no password is ever emailed.
        Mail::assertSent(UserInvitation::class, fn (UserInvitation $mail) => $mail->hasTo('grace@example.test'));
        $this->assertSame(AccountStatus::Pending, $mentee->fresh()->accountStatus());
        $this->assertNotNull($mentee->fresh()->invitation_sent_at);

        // Audit trail: account, mentorship and the mentor-specific creation record.
        foreach (['users.created', 'mentorships.assigned', 'mentees.created_by_mentor', 'users.invitation_sent'] as $action) {
            $this->assertTrue(AuditLog::where('action', $action)->where('user_id', $this->mentor->id)->exists(), $action);
        }
    }

    public function test_administrators_are_notified_and_the_mentor_learns_about_delivery_and_activation(): void
    {
        Mail::fake();
        $this->configureSmtp();
        $otherMentor = User::factory()->mentor()->create();
        $superAdmin = User::factory()->superAdmin()->create();

        $mentee = app(CreateMentee::class)->handle($this->mentor, ['name' => 'Linus', 'email' => 'linus@example.test', 'locale' => 'en']);

        // Administrators oversee (no approval step); the acting mentor gets no self-notification for creation.
        $this->assertSame([NotificationType::MenteeCreated->value], $this->kinds($this->admin));
        $adminNotification = $this->admin->notifications()->first();
        $this->assertSame(route('mentees.show', $mentee), $adminNotification->data['url']);
        $this->assertSame([NotificationType::InvitationDelivery->value], $this->kinds($this->mentor));
        $this->assertSame(0, $otherMentor->notifications()->count());
        $this->assertSame(0, $superAdmin->notifications()->count());

        // The mentee activates: the mentor (and administrators) are told, the mentee is not.
        $token = Password::broker('invitations')->createToken($mentee->fresh());
        app(ActivateAccount::class)->handle(['email' => $mentee->email, 'token' => $token, 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9']);

        $activation = $this->mentor->notifications()->where('data->kind', NotificationType::AccountActivated->value)->first();
        $this->assertNotNull($activation);
        $this->assertSame(route('mentees.show', $mentee), $activation->data['url']);
        $this->assertTrue($this->admin->notifications()->where('data->kind', NotificationType::AccountActivated->value)->exists());
        $this->assertFalse($mentee->notifications()->where('data->kind', NotificationType::AccountActivated->value)->exists());
        $this->assertSame(0, $otherMentor->notifications()->count());
    }

    public function test_failed_invitation_notifies_the_mentor_and_administrators(): void
    {
        // No mail server configured: the invitation fails permanently.
        $mentee = app(CreateMentee::class)->handle($this->mentor, ['name' => 'Ken', 'email' => 'ken@example.test', 'locale' => 'en']);

        $this->assertSame(AccountStatus::DeliveryFailed, $mentee->fresh()->accountStatus());
        $failure = $this->mentor->notifications()->where('data->kind', NotificationType::InvitationDelivery->value)->first();
        $this->assertTrue($failure->data['action_required']);
        $this->assertTrue($this->admin->notifications()->where('data->kind', NotificationType::InvitationDelivery->value)->exists());
        // Administrators open the account in Users; the mentor opens the mentee profile.
        $this->assertStringContainsString('/admin/users', $this->admin->notifications()->where('data->kind', NotificationType::InvitationDelivery->value)->first()->data['url']);
        $this->assertSame(route('mentees.show', $mentee), $failure->data['url']);

        // The operational Inbox lists it until the invitation is resent.
        $inbox = collect(app(OperationalInbox::class)->sections($this->mentor))->firstWhere('key', 'invitations');
        $this->assertSame(1, $inbox['count']);
        $this->assertSame('Ken', $inbox['items']->first()['title']);
        $this->assertNull(collect(app(OperationalInbox::class)->sections(User::factory()->mentor()->create()))->firstWhere('key', 'invitations'));
    }

    public function test_role_and_mentor_cannot_be_chosen_by_the_mentor(): void
    {
        Mail::fake();
        $otherMentor = User::factory()->mentor()->create();

        // Extra keys are ignored: the role is always mentee and the mentor always the actor.
        $mentee = app(CreateMentee::class)->handle($this->mentor, [
            'name' => 'Eve', 'email' => 'eve@example.test', 'locale' => 'en',
            'role' => Role::Admin->value, 'mentor_id' => $otherMentor->id, 'is_active' => false,
        ]);

        $this->assertSame([Role::Mentee->value], $mentee->getRoleNames()->all());
        $this->assertFalse($mentee->hasRoleEnum(Role::Admin));
        $this->assertTrue($mentee->is_active);
        $this->assertTrue($this->mentor->isMentorOf($mentee));
        $this->assertFalse($otherMentor->isMentorOf($mentee));

        // The Livewire component has no role/mentor properties to tamper with.
        foreach (['role', 'mentor_id'] as $property) {
            try {
                Livewire::actingAs($this->mentor)->test(Index::class)->set($property, 'admin');
                $this->fail("The component should not expose {$property}.");
            } catch (PublicPropertyNotFoundException) {
            }
        }
    }

    public function test_mentors_do_not_receive_general_user_or_mentorship_management(): void
    {
        $this->assertTrue($this->mentor->can(Permission::CreateMentees->value));
        $this->assertFalse($this->mentor->can(Permission::ManageUsers->value));
        $this->assertFalse($this->mentor->can(Permission::ManageMentorships->value));
        $this->assertFalse($this->mentor->can('create', User::class));
        $this->assertTrue($this->mentor->can('createMentee'));

        foreach ([$this->admin, User::factory()->mentee()->create(), User::factory()->superAdmin()->create()] as $user) {
            $this->assertFalse($user->can('createMentee'), $user->primaryRole()->value);
        }

        $this->actingAs($this->mentor)->get(route('admin.users.create'))->assertForbidden();
        $this->actingAs($this->mentor)->get(route('admin.mentorships.index'))->assertForbidden();
        $this->assertContains(__('Add mentee'), array_column(QuickActions::for($this->mentor), 'label'));
    }

    public function test_non_mentors_cannot_create_mentees(): void
    {
        $mentee = User::factory()->mentee()->create();

        $this->expectException(AuthorizationException::class);
        app(CreateMentee::class)->handle($mentee, ['name' => 'X', 'email' => 'x@example.test', 'locale' => 'en']);
    }

    public function test_inactive_mentor_cannot_create_mentees(): void
    {
        $this->mentor->forceFill(['is_active' => false])->save();
        $this->assertFalse($this->mentor->fresh()->can('createMentee'));
    }

    public function test_existing_accounts_cannot_be_taken_over(): void
    {
        Mail::fake();
        $otherMentor = User::factory()->mentor()->create();
        $existing = User::factory()->mentee()->create(['email' => 'taken@example.test']);
        Mentorship::factory()->create(['mentor_id' => $otherMentor->id, 'mentee_id' => $existing->id]);
        $admin = User::factory()->admin()->create(['email' => 'boss@example.test']);

        foreach (['taken@example.test', 'TAKEN@example.test', 'boss@example.test'] as $email) {
            $this->createViaUi(['name' => 'Someone', 'email' => $email, 'locale' => 'en'])
                ->assertHasErrors('email')
                ->assertSee(__('An account already uses this email address. Ask an administrator to assign this person to you.'));
        }

        // Nothing changed for the existing accounts.
        $this->assertTrue($otherMentor->isMentorOf($existing));
        $this->assertFalse($this->mentor->isMentorOf($existing));
        $this->assertSame(1, Mentorship::where('mentee_id', $existing->id)->count());
        $this->assertSame([Role::Admin->value], $admin->fresh()->getRoleNames()->all());
        Mail::assertNothingSent();
        $this->assertSame(0, $this->admin->notifications()->count());
    }

    public function test_cohort_must_be_one_of_the_mentors_cohorts(): void
    {
        Mail::fake();
        $mine = Cohort::factory()->create(['name' => 'Mine']);
        $this->mentor->forceFill(['cohort_id' => $mine->id])->save();
        $withMentee = Cohort::factory()->create(['name' => 'With my mentee']);
        $mentee = User::factory()->mentee()->create(['cohort_id' => $withMentee->id]);
        Mentorship::factory()->create(['mentor_id' => $this->mentor->id, 'mentee_id' => $mentee->id]);
        $foreign = Cohort::factory()->create(['name' => 'Foreign']);
        $archived = Cohort::factory()->create(['name' => 'Archived', 'status' => CohortStatus::Archived]);
        $mentee->forceFill(['cohort_id' => $withMentee->id])->save();

        $this->assertEqualsCanonicalizing([$mine->id, $withMentee->id], CreateMentee::cohortsFor($this->mentor->fresh())->pluck('id')->all());

        foreach ([$foreign, $archived] as $cohort) {
            $this->createViaUi(['name' => 'Bob', 'email' => "bob{$cohort->id}@example.test", 'locale' => 'en', 'cohort_id' => (string) $cohort->id])
                ->assertHasErrors('cohort_id');
        }

        $this->createViaUi(['name' => 'Bob', 'email' => 'bob@example.test', 'locale' => 'en', 'cohort_id' => (string) $withMentee->id], $this->mentor->fresh())
            ->assertHasNoErrors();
        $this->assertSame($withMentee->id, User::where('email', 'bob@example.test')->value('cohort_id'));
    }

    public function test_cohort_field_is_hidden_without_authorized_cohorts(): void
    {
        Livewire::actingAs($this->mentor)->test(Index::class)
            ->assertSee(__('Add mentee'))
            ->assertDontSee(__('No cohort'));
    }

    public function test_failed_transactions_create_neither_accounts_nor_notifications(): void
    {
        Mail::fake();
        $this->configureSmtp();

        // Simulate a failure after the account was written (e.g. the notifier or audit store fails).
        $this->mock(Notifier::class, function ($mock) {
            $mock->shouldReceive('mentorAssigned')->andReturnNull();
            $mock->shouldReceive('menteeCreated')->andThrow(new RuntimeException('Boom'));
        });

        try {
            app(CreateMentee::class)->handle($this->mentor, ['name' => 'Rollback', 'email' => 'rollback@example.test', 'locale' => 'en']);
            $this->fail('The exception should propagate.');
        } catch (RuntimeException) {
        }

        $this->assertFalse(User::where('email', 'rollback@example.test')->exists());
        $this->assertSame(0, Mentorship::where('mentor_id', $this->mentor->id)->count());
        $this->assertFalse(AuditLog::where('action', 'mentees.created_by_mentor')->exists());
        Mail::assertNothingSent();
        $this->assertSame(0, $this->admin->notifications()->count());
        $this->assertSame(0, $this->mentor->notifications()->count());
    }

    public function test_creation_is_rate_limited(): void
    {
        Mail::fake();

        for ($i = 0; $i < CreateMentee::MAX_PER_HOUR; $i++) {
            app(CreateMentee::class)->handle($this->mentor, ['name' => "Mentee {$i}", 'email' => "m{$i}@example.test", 'locale' => 'en']);
        }

        $this->createViaUi(['name' => 'One too many', 'email' => 'many@example.test', 'locale' => 'en'])->assertHasErrors('email');
        $this->assertFalse(User::where('email', 'many@example.test')->exists());
    }

    public function test_mentor_sees_invitation_statuses_and_resends_only_own_invitations(): void
    {
        Mail::fake();
        $this->configureSmtp();
        $pending = User::factory()->mentee()->pendingActivation()->create(['name' => 'Pending One']);
        $failed = User::factory()->mentee()->pendingActivation()->create(['name' => 'Failed One', 'invitation_failed_at' => now(), 'invitation_error' => 'Mailbox unavailable']);
        $active = User::factory()->mentee()->create(['name' => 'Active One']);
        foreach ([$pending, $failed, $active] as $m) {
            Mentorship::factory()->create(['mentor_id' => $this->mentor->id, 'mentee_id' => $m->id]);
        }
        $unrelated = User::factory()->mentee()->pendingActivation()->create(['name' => 'Not Mine']);
        Mentorship::factory()->create(['mentee_id' => $unrelated->id]);
        $unassigned = User::factory()->mentee()->pendingActivation()->create();
        $admin = User::factory()->admin()->pendingActivation()->create();

        Livewire::actingAs($this->mentor)->test(Index::class)
            ->assertSee(['Pending One', 'Failed One', 'Active One'])
            ->assertDontSee('Not Mine')
            ->assertSee([__('Pending activation'), __('Email delivery failed'), __('Active')])
            ->call('resendInvitation', $failed->id)->assertHasNoErrors();

        Mail::assertSent(UserInvitation::class, fn ($mail) => $mail->hasTo($failed->email));
        $this->assertSame(AccountStatus::Pending, $failed->fresh()->accountStatus());

        foreach ([$unrelated, $unassigned, $admin, $active] as $target) {
            Livewire::actingAs($this->mentor)->test(Index::class)->call('resendInvitation', $target->id)->assertForbidden();
        }
        Mail::assertNotSent(UserInvitation::class, fn ($mail) => $mail->hasTo($unrelated->email) || $mail->hasTo($admin->email));
    }

    public function test_resend_uses_the_existing_rate_limit(): void
    {
        Mail::fake();
        $this->configureSmtp();
        $pending = User::factory()->mentee()->pendingActivation()->create();
        Mentorship::factory()->create(['mentor_id' => $this->mentor->id, 'mentee_id' => $pending->id]);
        RateLimiter::clear('user-invitation:'.$pending->id);

        $component = Livewire::actingAs($this->mentor)->test(Index::class);
        for ($i = 0; $i < 3; $i++) {
            $component->call('resendInvitation', $pending->id)->assertHasNoErrors();
        }

        $component->call('resendInvitation', $pending->id)->assertHasErrors('user');
    }

    public function test_quick_action_opens_the_form_only_for_authorized_mentors(): void
    {
        Livewire::withQueryParams(['new' => 1])->actingAs($this->mentor)->test(Index::class)->assertSet('openOnLoad', true);

        $menteeManager = User::factory()->mentor()->create();
        $menteeManager->roles()->first()->revokePermissionTo(Permission::CreateMentees->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        Livewire::withQueryParams(['new' => 1])->actingAs($menteeManager->fresh())->test(Index::class)
            ->assertSet('openOnLoad', false)
            ->assertDontSee(__('Add mentee'))
            ->call('openCreate')->assertForbidden();
    }

    public function test_reference_seeder_grants_the_permission_to_existing_mentors(): void
    {
        // Simulate a production database seeded before the permission existed.
        \Spatie\Permission\Models\Role::findByName(Role::Mentor->value)->revokePermissionTo(Permission::CreateMentees->value);
        app(PermissionRegistrar::class)->forgetCachedPermissions();
        $this->assertFalse($this->mentor->fresh()->can(Permission::CreateMentees->value));

        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertTrue($this->mentor->fresh()->can(Permission::CreateMentees->value));
        $this->assertFalse($this->admin->fresh()->can(Permission::CreateMentees->value));
    }

    public function test_existing_admin_invitation_workflow_is_unchanged(): void
    {
        Mail::fake();
        $this->configureSmtp();

        Livewire::actingAs($this->admin)->test(Form::class)
            ->set('name', 'New Mentor')->set('email', 'new-mentor@example.test')->set('role', 'mentor')->set('locale', 'en')
            ->call('save')->assertHasNoErrors();

        $user = User::where('email', 'new-mentor@example.test')->firstOrFail();
        $this->assertTrue($user->hasRoleEnum(Role::Mentor));
        Mail::assertSent(UserInvitation::class, fn ($mail) => $mail->hasTo($user->email));
        // Not a mentee: no mentor is told, no "mentee created" notification.
        $this->assertSame(0, $this->admin->notifications()->count());
    }
}
