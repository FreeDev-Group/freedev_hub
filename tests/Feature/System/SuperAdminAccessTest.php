<?php

namespace Tests\Feature\System;

use App\Enums\Role;
use App\Livewire\Admin\Users\Form as UserForm;
use App\Livewire\System\Security;
use App\Models\AuditLog;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\SystemSettings;
use App\Support\Navigation;
use Illuminate\Support\Facades\Notification;
use Livewire\Livewire;

class SuperAdminAccessTest extends SystemTestCase
{
    private const PAGES = ['system.dashboard', 'system.general', 'system.mail', 'system.integrations', 'system.resources', 'system.features', 'system.health', 'system.security', 'system.audit'];

    public function test_super_admin_opens_every_system_page(): void
    {
        $this->actingAs($this->root)->withSession(['auth.password_confirmed_at' => time()]);

        foreach (self::PAGES as $route) {
            $this->get(route($route))->assertOk();
        }

        $this->get(route('dashboard'))->assertRedirect(route('system.dashboard'));
    }

    public function test_other_roles_are_forbidden(): void
    {
        foreach ([User::factory()->admin()->create(), User::factory()->mentor()->create(), User::factory()->mentee()->create()] as $user) {
            $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()])->get(route('system.general'))->assertForbidden();
        }
    }

    public function test_two_factor_and_recent_password_are_required(): void
    {
        $withoutTwoFactor = User::factory()->superAdmin(twoFactor: false)->create();
        $this->actingAs($withoutTwoFactor)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('system.general'))->assertRedirect(route('settings.two-factor'));

        $this->actingAs($this->root)->withSession(['auth.password_confirmed_at' => time() - 3600])
            ->get(route('system.general'))->assertRedirect(route('password.confirm'));
    }

    public function test_technical_and_organizational_administration_are_separate(): void
    {
        $this->actingAs($this->root)->get(route('admin.users.index'))->assertForbidden();

        $routes = collect(Navigation::for($this->root))->flatten(1)->pluck('route');
        $this->assertTrue($routes->contains('system.general'));
        $this->assertFalse($routes->contains('admin.users.index'));

        // Administrators can neither edit super administrators nor grant the role.
        $admin = User::factory()->admin()->create();
        $this->actingAs($admin)->get(route('admin.users.edit', $this->root))->assertForbidden();
        Livewire::actingAs($admin)->test(UserForm::class)
            ->set('name', 'Mallory')->set('email', 'mallory@example.com')->set('role', Role::SuperAdmin->value)
            ->call('save')->assertHasErrors('role');
        $this->assertFalse(User::where('email', 'mallory@example.com')->exists());
    }

    public function test_last_active_super_admin_is_protected_and_invites_are_audited(): void
    {
        Notification::fake();
        $other = User::factory()->superAdmin()->create();

        Livewire::actingAs($this->root)->test(Security::class)
            ->call('setActive', $other->id, false)->assertHasNoErrors();
        $this->assertFalse($other->fresh()->is_active);

        // Only the acting super admin remains active; they cannot deactivate themselves.
        Livewire::actingAs($this->root)->test(Security::class)
            ->call('setActive', $this->root->id, false)->assertHasErrors('user');

        // With $other reactivated, the guard is about the last *active* account.
        Livewire::actingAs($this->root)->test(Security::class)->call('setActive', $other->id, true);
        $this->root->forceFill(['is_active' => false])->save();
        Livewire::actingAs($other)->test(Security::class)->call('setActive', $other->id, false)->assertHasErrors('user');

        $this->root->forceFill(['is_active' => true])->save();
        Livewire::actingAs($this->root)->test(Security::class)
            ->set('name', 'Riley Ops')->set('email', 'riley@example.com')
            ->call('invite')->assertHasNoErrors();

        $invited = User::where('email', 'riley@example.com')->firstOrFail();
        $this->assertTrue($invited->hasRoleEnum(Role::SuperAdmin));
        $this->assertTrue(AuditLog::where('action', 'security.super_admin_invited')->exists());
        $this->assertTrue(AuditLog::where('action', 'security.super_admin_deactivated')->where('subject_id', $other->id)->exists());
    }

    public function test_sensitive_actions_require_a_recent_password_confirmation(): void
    {
        session()->put('auth.password_confirmed_at', time() - 3600);

        Livewire::actingAs($this->root)->test(Security::class)
            ->set('name', 'Late')->set('email', 'late@example.com')
            ->call('invite')
            ->assertRedirect(route('password.confirm'));

        $this->assertFalse(User::where('email', 'late@example.com')->exists());
    }

    public function test_sessions_are_listed_by_hash_and_can_be_revoked(): void
    {
        $mentee = User::factory()->mentee()->create();
        \DB::table('sessions')->insert(['id' => 'secret-session-id', 'user_id' => $mentee->id, 'ip_address' => '203.0.113.5', 'user_agent' => 'Test', 'payload' => '', 'last_activity' => time()]);

        Livewire::actingAs($this->root)->test(Security::class)
            ->assertDontSee('secret-session-id')
            ->call('revoke', hash('sha256', 'secret-session-id'))
            ->assertHasNoErrors();

        $this->assertFalse(\DB::table('sessions')->where('id', 'secret-session-id')->exists());
        $this->assertTrue(AuditLog::where('action', 'security.session_revoked')->exists());
    }

    public function test_super_admin_login_requires_the_two_factor_challenge(): void
    {
        auth()->logout();
        $this->post(route('login.store'), ['email' => $this->root->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();
    }

    public function test_settings_survive_a_rotated_app_key(): void
    {
        SystemSetting::create(['key' => 'mail.password', 'value' => 'not-decryptable', 'is_encrypted' => true]);
        app(SystemSettings::class)->flush();

        $this->assertNull(app(SystemSettings::class)->get('mail.password'));
    }
}
