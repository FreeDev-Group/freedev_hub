<?php

namespace Tests\Feature\Settings;

use App\Livewire\Settings\Password;
use App\Livewire\Settings\Profile;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Livewire\Livewire;
use Tests\TestCase;

class SettingsTest extends TestCase
{
    use RefreshDatabase;

    public function test_settings_pages_render(): void
    {
        $this->actingAs(User::factory()->mentee()->create());

        $this->get(route('settings.profile'))->assertOk();
        $this->get(route('settings.password'))->assertOk();
        $this->get(route('settings.appearance'))->assertOk();
    }

    public function test_profile_can_be_updated(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Profile::class)
            ->set('name', 'Grace Hopper')
            ->set('email', 'grace@example.com')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('profile-updated');

        $user->refresh();
        $this->assertSame('Grace Hopper', $user->name);
        $this->assertSame('grace@example.com', $user->email);
        $this->assertNull($user->email_verified_at);
    }

    public function test_email_must_be_unique(): void
    {
        User::factory()->create(['email' => 'taken@example.com']);

        Livewire::actingAs(User::factory()->create())->test(Profile::class)
            ->set('email', 'taken@example.com')
            ->call('save')
            ->assertHasErrors('email');
    }

    public function test_locale_change_applies_to_interface(): void
    {
        $user = User::factory()->mentee()->create();

        Livewire::actingAs($user)->test(Profile::class)
            ->set('locale', 'fr')
            ->call('save')
            ->assertRedirect(route('settings.profile'));

        $this->assertSame('fr', $user->fresh()->locale);

        $this->actingAs($user->fresh())->get(route('dashboard'))->assertSee('Tableau de bord');
    }

    public function test_unsupported_locale_is_rejected(): void
    {
        Livewire::actingAs(User::factory()->create())->test(Profile::class)
            ->set('locale', 'xx')
            ->call('save')
            ->assertHasErrors('locale');
    }

    public function test_password_can_be_updated(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Password::class)
            ->set('current_password', 'password')
            ->set('password', 'new-Secure-password-2026')
            ->set('password_confirmation', 'new-Secure-password-2026')
            ->call('save')
            ->assertHasNoErrors()
            ->assertDispatched('password-updated');

        $this->assertTrue(Hash::check('new-Secure-password-2026', $user->fresh()->password));
    }

    public function test_current_password_is_required(): void
    {
        $user = User::factory()->create();

        Livewire::actingAs($user)->test(Password::class)
            ->set('current_password', 'wrong-password')
            ->set('password', 'new-Secure-password-2026')
            ->set('password_confirmation', 'new-Secure-password-2026')
            ->call('save')
            ->assertHasErrors('current_password');

        $this->assertTrue(Hash::check('password', $user->fresh()->password));
    }
}
