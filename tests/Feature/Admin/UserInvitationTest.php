<?php

namespace Tests\Feature\Admin;

use App\Actions\System\ManageSuperAdmins;
use App\Actions\System\SaveEmailTemplate;
use App\Actions\Users\CreateUser;
use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Jobs\SendUserInvitation;
use App\Livewire\Admin\Users\Form;
use App\Livewire\Admin\Users\Index;
use App\Mail\UserInvitation;
use App\Models\AuditLog;
use App\Models\EmailDelivery;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\SystemSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Queue;
use Livewire\Livewire;
use RuntimeException;
use Tests\TestCase;

class UserInvitationTest extends TestCase
{
    use RefreshDatabase;

    private User $admin;

    protected function setUp(): void
    {
        parent::setUp();
        $this->admin = User::factory()->admin()->create();
    }

    /**
     * SMTP configured in System Administration (Mail::fake() intercepts the actual send).
     */
    private function configureSmtp(string $host = 'smtp.freedev.test', int $port = 587, ?string $password = null): void
    {
        app(SystemSettings::class)->update('mail', [
            'mail.enabled' => true, 'mail.host' => $host, 'mail.port' => $port, 'mail.encryption' => 'none',
            'mail.username' => $password ? 'hub-mailer' : null, 'mail.password' => $password,
            'mail.from_address' => 'hub@freedev.test', 'mail.from_name' => 'FreeDev Hub',
        ], null);
    }

    private function invite(string $email, string $role = 'mentee', string $locale = 'en'): User
    {
        Livewire::actingAs($this->admin)->test(Form::class)
            ->set('name', 'Grace Hopper')->set('email', $email)->set('role', $role)->set('locale', $locale)
            ->call('save')->assertHasNoErrors();

        // The invited person opens the link in their own (guest) browser session.
        auth()->logout();

        return User::where('email', $email)->firstOrFail();
    }

    private function sentInvitation(User $user): UserInvitation
    {
        $sent = Mail::sent(UserInvitation::class, fn (UserInvitation $mail) => $mail->hasTo($user->email));
        $this->assertNotEmpty($sent, "No invitation sent to {$user->email}.");

        return $sent->last();
    }

    /**
     * @return array{0: string, 1: string} token, email from the activation link
     */
    private function linkParts(UserInvitation $mail): array
    {
        $url = $mail->activationUrl();
        preg_match('#/invitation/([^?]+)\?email=(.+)$#', $url, $m);

        return [$m[1], urldecode($m[2])];
    }

    public function test_each_organizational_role_is_invited_and_stays_pending(): void
    {
        Mail::fake();
        $this->configureSmtp();

        foreach ([Role::Admin, Role::Mentor, Role::Mentee] as $role) {
            $user = $this->invite("{$role->value}@example.test", $role->value);

            $this->assertTrue($user->isPendingActivation());
            $this->assertSame(AccountStatus::Pending, $user->accountStatus());
            $this->assertNotNull($user->invitation_sent_at);
            $this->assertEqualsWithDelta(now()->addHours(24)->timestamp, $user->invitation_expires_at->timestamp, 5);

            $mail = $this->sentInvitation($user);
            $html = $mail->render();
            $this->assertStringContainsString('Grace Hopper', $html);
            $this->assertStringContainsString($role->label(), $html);
            $this->assertStringContainsString('Activate my account', $html);
            $this->assertStringContainsString($user->invitation_expires_at->year, $html);
            $this->assertStringNotContainsString('password:', strtolower(strip_tags($html)));
            $this->assertTrue(AuditLog::where('action', 'users.invitation_sent')->where('subject_id', $user->id)->exists());
        }

        // Only the hash of each token is stored.
        $this->assertSame(3, DB::table('user_invitation_tokens')->count());
        [$token] = $this->linkParts($this->sentInvitation(User::where('email', 'mentee@example.test')->first()));
        $this->assertFalse(DB::table('user_invitation_tokens')->where('token', $token)->exists());
    }

    public function test_invitation_jobs_are_queued_only_after_the_transaction_commits(): void
    {
        // Real (sync) queue: Queue::fake() does not model after-commit dispatching.
        Mail::fake();
        $this->configureSmtp();
        $this->assertInstanceOf(ShouldQueueAfterCommit::class, new SendUserInvitation($this->admin));

        try {
            DB::transaction(function () {
                app(CreateUser::class)->handle(['name' => 'Rolled Back', 'email' => 'rollback@example.test', 'role' => 'mentor', 'locale' => 'en'], $this->admin);
                throw new RuntimeException('abort');
            });
        } catch (RuntimeException) {
        }

        Mail::assertNothingSent();
        $this->assertFalse(User::where('email', 'rollback@example.test')->exists());

        app(CreateUser::class)->handle(['name' => 'Committed', 'email' => 'commit@example.test', 'role' => 'mentor', 'locale' => 'en'], $this->admin);
        Mail::assertSent(UserInvitation::class, 1);
    }

    public function test_english_and_french_emails_follow_the_recipient_locale(): void
    {
        Mail::fake();
        $this->configureSmtp();

        $english = $this->sentInvitation($this->invite('en@example.test', 'mentor', 'en'));
        $this->assertSame('You are invited to join '.config('app.name'), $english->locale('en')->envelope()->subject);
        $html = $english->render();
        $this->assertStringContainsString('Hello Grace Hopper', $html);
        $this->assertStringContainsString('Link valid until', $html);

        $french = $this->sentInvitation($this->invite('fr@example.test', 'mentee', 'fr'));
        $this->assertSame('fr', $french->locale);
        $html = $french->render();
        $this->assertStringContainsString('Bonjour Grace Hopper', $html);
        $this->assertStringContainsString('Mentoré', $html);
        $this->assertStringContainsString('Activer mon compte', $html);
        $this->assertStringContainsString('Lien valide jusqu’au', $html);
    }

    public function test_the_invitation_template_is_editable_per_language(): void
    {
        Mail::fake();
        $this->configureSmtp();
        $root = User::factory()->superAdmin()->create();

        app(SaveEmailTemplate::class)->handle($root, 'user_invitation_fr', 'Bienvenue :name', "Salut :name, rôle :role.\n\n:url\n\nValide jusqu’au :expires.");

        $html = $this->sentInvitation($this->invite('custom@example.test', 'mentor', 'fr'))->render();
        $this->assertStringContainsString('Salut Grace Hopper, rôle Mentor.', $html);
    }

    public function test_the_invited_person_activates_the_account_and_can_log_in(): void
    {
        Mail::fake();
        $this->configureSmtp();
        $user = $this->invite('activate@example.test');
        [$token, $email] = $this->linkParts($this->sentInvitation($user));

        // Not usable before activation, even through "Forgot password?".
        $this->post(route('login.store'), ['email' => $email, 'password' => 'whatever'])->assertSessionHasErrors('email');
        Notification::fake();
        $this->post(route('password.email'), ['email' => $email]);
        Notification::assertNothingSent();

        $this->get(route('invitation.show', ['token' => $token, 'email' => $email]))
            ->assertOk()->assertSee('Welcome, Grace Hopper')->assertSee('Activate my account');

        $this->from(route('invitation.show', ['token' => $token, 'email' => $email]))
            ->post(route('invitation.store'), ['token' => $token, 'email' => $email, 'password' => 'correct-horse-9', 'password_confirmation' => 'different-9'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->isPendingActivation());

        $this->post(route('invitation.store'), ['token' => $token, 'email' => $email, 'password' => 'correct-horse-9', 'password_confirmation' => 'correct-horse-9'])
            ->assertRedirect(route('login'))->assertSessionHas('status');

        $user->refresh();
        $this->assertSame(AccountStatus::Active, $user->accountStatus());
        $this->assertNotNull($user->activated_at);
        $this->assertTrue(Hash::check('correct-horse-9', $user->password));
        $this->assertSame(0, DB::table('user_invitation_tokens')->count());
        $this->assertTrue(AuditLog::where('action', 'users.activated')->where('subject_id', $user->id)->exists());

        $this->post(route('login.store'), ['email' => $email, 'password' => 'correct-horse-9'])->assertRedirect('/dashboard');
        $this->assertAuthenticatedAs($user);
    }

    public function test_a_used_invitation_cannot_be_reused(): void
    {
        Mail::fake();
        $this->configureSmtp();
        [$token, $email] = $this->linkParts($this->sentInvitation($this->invite('reuse@example.test')));
        $payload = ['token' => $token, 'email' => $email, 'password' => 'first-password-1', 'password_confirmation' => 'first-password-1'];

        $this->post(route('invitation.store'), $payload)->assertRedirect(route('login'));

        $this->get(route('invitation.show', ['token' => $token, 'email' => $email]))->assertOk()->assertSee('This invitation link is no longer valid');
        $this->post(route('invitation.store'), ['password' => 'second-password-2', 'password_confirmation' => 'second-password-2'] + $payload)
            ->assertSessionHasErrors('password');
        $this->assertTrue(Hash::check('first-password-1', User::where('email', $email)->first()->password));
    }

    public function test_expired_and_invalid_invitations_are_rejected(): void
    {
        Mail::fake();
        $this->configureSmtp();
        $user = $this->invite('expired@example.test');
        [$token, $email] = $this->linkParts($this->sentInvitation($user));

        $this->get(route('invitation.show', ['token' => 'not-the-token', 'email' => $email]))->assertSee('This invitation link is no longer valid');
        $this->get(route('invitation.show', ['token' => $token, 'email' => 'someone-else@example.test']))->assertSee('This invitation link is no longer valid');

        $this->travel(25)->hours();

        $this->assertSame(AccountStatus::InvitationExpired, $user->fresh()->accountStatus());
        $this->get(route('invitation.show', ['token' => $token, 'email' => $email]))->assertSee('This invitation link is no longer valid');
        $this->post(route('invitation.store'), ['token' => $token, 'email' => $email, 'password' => 'late-password-1', 'password_confirmation' => 'late-password-1'])
            ->assertSessionHasErrors('password');
        $this->assertTrue($user->fresh()->isPendingActivation());

        Livewire::actingAs($this->admin)->test(Index::class)->set('status', 'expired')
            ->assertSee('expired@example.test')->assertSee('Invitation expired');
    }

    public function test_invitation_validity_is_configurable(): void
    {
        Mail::fake();
        $this->configureSmtp();
        app(SystemSettings::class)->update('general', ['general.invitation_expiry_hours' => 72], null);

        $user = $this->invite('long@example.test');
        [$token, $email] = $this->linkParts($this->sentInvitation($user));

        $this->assertEqualsWithDelta(now()->addHours(72)->timestamp, $user->invitation_expires_at->timestamp, 5);
        $this->travel(48)->hours();
        $this->get(route('invitation.show', ['token' => $token, 'email' => $email]))->assertSee('Welcome, Grace Hopper');
    }

    public function test_resending_replaces_the_previous_link_and_is_rate_limited(): void
    {
        Mail::fake();
        $this->configureSmtp();
        $user = $this->invite('resend@example.test');
        [$oldToken, $email] = $this->linkParts($this->sentInvitation($user));

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('resendInvitation', $user->id)->assertHasNoErrors();

        Mail::assertSent(UserInvitation::class, 2);
        auth()->logout();
        [$newToken] = $this->linkParts($this->sentInvitation($user));
        $this->assertNotSame($oldToken, $newToken);
        $this->get(route('invitation.show', ['token' => $oldToken, 'email' => $email]))->assertSee('This invitation link is no longer valid');
        $this->get(route('invitation.show', ['token' => $newToken, 'email' => $email]))->assertSee('Welcome, Grace Hopper');
        $this->assertTrue(AuditLog::where('action', 'users.invitation_resent')->exists());

        $index = Livewire::actingAs($this->admin)->test(Index::class);
        $index->call('resendInvitation', $user->id)->assertHasNoErrors();
        $index->call('resendInvitation', $user->id)->assertHasNoErrors();
        $index->call('resendInvitation', $user->id)->assertHasErrors('user');
        Mail::assertSent(UserInvitation::class, 4);
    }

    public function test_unauthorized_invitation_actions_are_refused(): void
    {
        Queue::fake();
        $pending = User::factory()->mentee()->pendingActivation()->create();
        $active = User::factory()->mentor()->create();
        $root = User::factory()->superAdmin()->create();
        $mentor = User::factory()->mentor()->create();

        $this->assertTrue($this->admin->can('invite', $pending));
        $this->assertFalse($this->admin->can('invite', $active));
        $this->assertFalse($this->admin->can('invite', $root));
        $this->assertFalse($mentor->can('invite', $pending));
        $this->assertFalse($root->can('invite', $pending), 'Super administrators do not manage organizational accounts.');

        Livewire::actingAs($this->admin)->test(Index::class)->call('resendInvitation', $active->id)->assertForbidden();
        Livewire::actingAs($this->admin)->test(Index::class)->call('resendInvitation', $root->id)->assertForbidden();
        $this->actingAs($mentor)->get(route('admin.users.index'))->assertForbidden();

        $pending->forceFill(['is_active' => false])->save();
        $this->assertFalse($this->admin->can('invite', $pending->fresh()));
        Queue::assertNothingPushed();

        // Signed-in users cannot open invitation links.
        $this->actingAs($this->admin)->get(route('invitation.show', ['token' => 'x', 'email' => $pending->email]))->assertRedirect();
    }

    public function test_smtp_failure_is_retried_then_reported_without_secrets(): void
    {
        // Nothing listens on port 1: the SMTP connection is refused.
        $this->configureSmtp('127.0.0.1', 1, 'smtp-secret-password');
        $user = User::factory()->mentee()->pendingActivation()->create();
        $job = new SendUserInvitation($user, $this->admin);

        $this->assertSame(3, $job->tries);
        $this->assertSame([60, 300], $job->backoff());

        try {
            app()->call([$job, 'handle']);
            $this->fail('The SMTP failure was not reported.');
        } catch (RuntimeException $e) {
            $this->assertStringNotContainsString('smtp-secret-password', $e->getMessage());
            $job->failed($e);
        }

        $user->refresh();
        $this->assertSame(AccountStatus::DeliveryFailed, $user->accountStatus());
        $this->assertNull($user->invitation_sent_at);
        $this->assertNotEmpty($user->invitation_error);
        $this->assertStringNotContainsString('smtp-secret-password', $user->invitation_error);
        $this->assertSame(0, DB::table('user_invitation_tokens')->count());
        $this->assertTrue(EmailDelivery::where('recipient', $user->email)->where('status', 'failed')->exists());
        $this->assertFalse(EmailDelivery::where('status', 'sent')->exists());
        $this->assertTrue(AuditLog::where('action', 'users.invitation_failed')->where('subject_id', $user->id)->exists());

        Livewire::actingAs($this->admin)->test(Index::class)->set('status', 'delivery_failed')
            ->assertSee($user->email)->assertSee('Email delivery failed')->assertSee('Resend invitation');
    }

    public function test_a_mailer_that_only_logs_is_never_reported_as_delivered(): void
    {
        config(['mail.default' => 'log']);
        $user = User::factory()->mentor()->pendingActivation()->create();

        app()->call([new SendUserInvitation($user), 'handle']);

        $user->refresh();
        $this->assertSame(AccountStatus::DeliveryFailed, $user->accountStatus());
        $this->assertStringContainsString('does not send emails', $user->invitation_error);
        $this->assertSame(0, DB::table('user_invitation_tokens')->count());

        // Other messages handed to such a mailer are logged as not delivered.
        Mail::raw('Hello', fn ($m) => $m->to('someone@example.test')->subject('Hello'));
        $this->assertSame('not_delivered', EmailDelivery::where('subject', 'Hello')->value('status'));
    }

    public function test_queue_workers_use_smtp_settings_saved_after_they_booted(): void
    {
        Mail::fake();
        $settings = app(SystemSettings::class);
        $settings->get('mail.enabled'); // the worker loaded settings at boot (SMTP disabled)

        // Another process (the web UI) saves SMTP settings and clears the shared cache.
        foreach (['mail.enabled' => '1', 'mail.host' => 'smtp.updated.test', 'mail.port' => '587', 'mail.encryption' => 'tls', 'mail.from_address' => 'hub@freedev.test'] as $key => $value) {
            SystemSetting::create(['key' => $key, 'value' => $value, 'is_encrypted' => false]);
        }
        SystemSetting::create(['key' => 'mail.password', 'value' => Crypt::encryptString('pw'), 'is_encrypted' => true]);
        Cache::forget('system_settings.v1');

        $user = User::factory()->mentee()->pendingActivation()->create();
        app()->call([new SendUserInvitation($user), 'handle']);

        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp.updated.test', config('mail.mailers.smtp.host'));
        $this->sentInvitation($user);
        $this->assertSame(AccountStatus::Pending, $user->fresh()->accountStatus());
    }

    public function test_jobs_skip_accounts_activated_or_deactivated_in_the_meantime(): void
    {
        Mail::fake();
        $this->configureSmtp();

        foreach ([User::factory()->mentee()->create(), User::factory()->mentee()->pendingActivation()->inactive()->create()] as $user) {
            app()->call([new SendUserInvitation($user), 'handle']);
        }

        Mail::assertNothingSent();
    }

    public function test_users_list_shows_every_account_status(): void
    {
        User::factory()->mentee()->create(['email' => 'active@example.test']);
        User::factory()->mentee()->pendingActivation()->create(['email' => 'pending@example.test', 'invitation_sent_at' => now(), 'invitation_expires_at' => now()->addDay()]);
        User::factory()->mentee()->pendingActivation()->create(['email' => 'late@example.test', 'invitation_sent_at' => now()->subDays(2), 'invitation_expires_at' => now()->subDay()]);
        User::factory()->mentee()->pendingActivation()->create(['email' => 'bounced@example.test', 'invitation_failed_at' => now(), 'invitation_error' => 'Connection refused']);
        User::factory()->mentee()->inactive()->create(['email' => 'gone@example.test']);

        $index = Livewire::actingAs($this->admin)->test(Index::class)
            ->assertSee(['Active', 'Pending activation', 'Invitation expired', 'Email delivery failed', 'Deactivated', 'Connection refused']);

        foreach (['active' => 'active@', 'pending' => 'pending@', 'expired' => 'late@', 'delivery_failed' => 'bounced@', 'inactive' => 'gone@'] as $status => $email) {
            $index->set('status', $status)->assertSee($email);
            foreach (['active@', 'pending@', 'late@', 'bounced@', 'gone@'] as $other) {
                if ($other !== $email) {
                    $index->assertDontSee($other.'example.test');
                }
            }
        }
    }

    public function test_existing_accounts_stay_active_after_the_migration(): void
    {
        $this->artisan('migrate:rollback', ['--path' => 'database/migrations/2026_12_05_000001_add_account_activation_to_users_table.php'])->assertSuccessful();

        DB::table('users')->insert(['name' => 'Legacy', 'email' => 'legacy@example.test', 'password' => Hash::make('legacy-password'), 'locale' => 'en', 'is_active' => true, 'created_at' => '2026-11-01 10:00:00', 'updated_at' => now()]);
        DB::table('users')->insert(['name' => 'Legacy Off', 'email' => 'legacy-off@example.test', 'password' => Hash::make('x'), 'locale' => 'en', 'is_active' => false, 'created_at' => '2026-11-01 10:00:00', 'updated_at' => now()]);

        $this->artisan('migrate')->assertSuccessful();

        $legacy = User::where('email', 'legacy@example.test')->first();
        $this->assertSame('2026-11-01 10:00:00', $legacy->activated_at->format('Y-m-d H:i:s'));
        $this->assertSame(AccountStatus::Active, $legacy->accountStatus());
        $this->assertSame(AccountStatus::Deactivated, User::where('email', 'legacy-off@example.test')->first()->accountStatus());
        $this->assertSame(0, User::whereNull('activated_at')->count());

        $this->post(route('login.store'), ['email' => 'legacy@example.test', 'password' => 'legacy-password'])->assertRedirect('/dashboard');
    }

    public function test_super_administrator_provisioning_is_unchanged(): void
    {
        Notification::fake();
        Queue::fake();
        $root = User::factory()->superAdmin()->create();

        $invited = app(ManageSuperAdmins::class)->invite($root, 'Second Root', 'root2@example.test');

        $this->assertFalse($invited->isPendingActivation());
        Notification::assertSentTo($invited, ResetPassword::class);
        Queue::assertNotPushed(SendUserInvitation::class);

        // Mandatory 2FA still applies at sign-in.
        auth()->logout();
        $this->post(route('login.store'), ['email' => $root->email, 'password' => 'password'])->assertRedirect(route('two-factor.login'));
    }
}
