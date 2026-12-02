<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\TwoFactor;
use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Encryption\Encrypter;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PragmaRX\Google2FA\Google2FA;
use Tests\TestCase;

/**
 * Regression: a super administrator without 2FA must be able to enroll from /settings/two-factor and then
 * reach System Administration (mandatory 2FA preserved).
 */
class TwoFactorEnrollmentTest extends TestCase
{
    use RefreshDatabase;

    private function enrollee(): User
    {
        return User::factory()->superAdmin(twoFactor: false)->create();
    }

    public function test_page_requires_a_recent_password_confirmation_and_returns_to_it(): void
    {
        $user = $this->enrollee();

        $this->actingAs($user)->get(route('settings.two-factor'))->assertRedirect(route('password.confirm'));

        $this->post(route('password.confirm.store'), ['password' => 'wrong-password'])
            ->assertSessionHasErrors('password');

        $this->post(route('password.confirm.store'), ['password' => 'password'])
            ->assertRedirect(route('settings.two-factor'));

        $this->get(route('settings.two-factor'))->assertOk()
            ->assertSee(__('Enable two-factor authentication'));
    }

    public function test_system_administration_sends_an_unenrolled_super_admin_to_enrollment(): void
    {
        $this->actingAs($this->enrollee())->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('system.dashboard'))->assertRedirect(route('settings.two-factor'));
    }

    public function test_complete_enrollment_then_system_administration_access(): void
    {
        $user = $this->enrollee();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);

        $component = Livewire::test(TwoFactor::class)
            ->call('enable')
            ->assertHasNoErrors()
            ->assertSee(__('Setup key'))
            ->assertSeeHtml('<svg');

        $user->refresh();
        $this->assertNotNull($user->two_factor_secret);
        $this->assertNull($user->two_factor_confirmed_at);

        // Wrong, malformed and empty codes give meaningful errors and leave enrollment pending.
        $component->set('code', '000000')->call('confirm')
            ->assertHasErrors('code')->assertSee(__('The provided two factor authentication code was invalid.'));
        $component->set('code', '12ab')->call('confirm')
            ->assertHasErrors(['code' => 'digits'])->assertSee(__('Enter the 6-digit code shown in your authenticator app.'));
        $component->set('code', '')->call('confirm')->assertHasErrors(['code' => 'required']);
        $this->assertNull($user->fresh()->two_factor_confirmed_at);

        // Codes copied with a space ("123 456") are accepted.
        $otp = app(Google2FA::class)->getCurrentOtp(decrypt($user->two_factor_secret));
        $component->set('code', substr($otp, 0, 3).' '.substr($otp, 3))->call('confirm')
            ->assertHasNoErrors()
            ->assertSee(__('Enabled'))
            ->assertSee(__('Continue to System Administration'));

        $user->refresh();
        $this->assertTrue($user->hasConfirmedTwoFactor());
        $this->assertCount(8, $user->recoveryCodes());
        foreach ($user->recoveryCodes() as $recoveryCode) {
            $component->assertSee($recoveryCode);
        }
        $this->assertTrue(AuditLog::where('action', 'security.two_factor_enabled')->exists());

        $this->get(route('system.dashboard'))->assertOk();
    }

    public function test_regenerated_recovery_codes_replace_the_previous_ones(): void
    {
        $user = User::factory()->superAdmin()->create();
        $before = $user->recoveryCodes();

        session()->put('auth.password_confirmed_at', time());
        Livewire::actingAs($user)->test(TwoFactor::class)->call('regenerate')->assertHasNoErrors();

        $after = $user->fresh()->recoveryCodes();
        $this->assertCount(8, $after);
        $this->assertEmpty(array_intersect($before, $after));
    }

    public function test_actions_redirect_to_password_confirmation_once_it_expires(): void
    {
        $user = $this->enrollee();
        $this->actingAs($user)->withSession(['auth.password_confirmed_at' => time()]);
        $component = Livewire::test(TwoFactor::class);

        session()->put('auth.password_confirmed_at', time() - 3600);
        $component->call('enable')->assertRedirect(route('password.confirm'));

        $this->assertNull($user->fresh()->two_factor_secret);
        $this->assertNotNull(session('url.intended'));
    }

    public function test_pending_setup_encrypted_with_a_previous_app_key_can_be_restarted(): void
    {
        $oldKey = new Encrypter(random_bytes(32), 'AES-256-CBC');
        $user = $this->enrollee();
        $user->forceFill(['two_factor_secret' => $oldKey->encrypt('JBSWY3DPEHPK3PXP')])->save();

        session()->put('auth.password_confirmed_at', time());
        Livewire::actingAs($user)->test(TwoFactor::class)
            ->assertSee(__('Your previous setup can no longer be read. Start again to get a new QR code.'))
            ->call('enable')
            ->assertHasNoErrors()
            ->assertSee(__('Setup key'));

        $this->assertNotSame('JBSWY3DPEHPK3PXP', decrypt($user->fresh()->two_factor_secret));
    }

    public function test_super_admin_cannot_disable_two_factor(): void
    {
        $user = User::factory()->superAdmin()->create();

        session()->put('auth.password_confirmed_at', time());
        Livewire::actingAs($user)->test(TwoFactor::class)->call('disable')->assertHasErrors('code');

        $this->assertTrue($user->fresh()->hasConfirmedTwoFactor());
    }

    public function test_enrolled_super_admin_signs_in_with_a_totp_code(): void
    {
        $user = User::factory()->superAdmin()->create();

        $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
            ->assertRedirect(route('two-factor.login'));
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => '000000'])->assertSessionHasErrors('code');
        $this->assertGuest();

        $this->post(route('two-factor.login.store'), ['code' => app(Google2FA::class)->getCurrentOtp('JBSWY3DPEHPK3PXP')]);
        $this->assertAuthenticatedAs($user);
    }
}
