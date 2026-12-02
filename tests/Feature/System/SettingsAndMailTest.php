<?php

namespace Tests\Feature\System;

use App\Livewire\System\General;
use App\Livewire\System\Mail as MailPage;
use App\Models\AuditLog;
use App\Models\EmailDelivery;
use App\Models\EmailTemplate;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\ConfigurationApplier;
use App\Services\System\HostGuard;
use App\Services\System\MailTester;
use App\Services\System\SystemSettings;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

class SettingsAndMailTest extends SystemTestCase
{
    private function fakeTester(bool $ok): void
    {
        $this->app->instance(MailTester::class, new class($ok) extends MailTester
        {
            public function __construct(private bool $ok) {}

            public function test(array $mail): array
            {
                return ['ok' => $this->ok, 'message' => $this->ok ? 'Connected' : 'Connection refused'];
            }
        });
    }

    private function mailForm(string $password = 'smtp-pass-123')
    {
        return Livewire::actingAs($this->root)->test(MailPage::class)
            ->set('enabled', true)->set('host', 'smtp.example.com')->set('port', '587')->set('encryption', 'tls')
            ->set('username', 'mailer')->set('password', $password)
            ->set('from_address', 'hub@example.com')->set('from_name', 'Hub');
    }

    public function test_general_settings_are_applied_and_revertible(): void
    {
        Storage::fake('local');

        Livewire::actingAs($this->root)->test(General::class)
            ->set('app_name', 'FreeDev Academy')->set('default_locale', 'fr')->set('timezone', 'Africa/Kinshasa')
            ->set('password_link_expiry', '120')->set('logo', UploadedFile::fake()->image('logo.png', 128, 128))
            ->call('save')->assertHasNoErrors();

        app(ConfigurationApplier::class)->apply();
        $this->assertSame('FreeDev Academy', config('app.name'));
        $this->assertSame('fr', config('app.locale'));
        $this->assertSame(120, config('auth.passwords.users.expire'));
        $this->get(route('branding.logo'))->assertOk();

        Livewire::actingAs($this->root)->test(General::class)->set('timezone', 'Not/AZone')->call('save')->assertHasErrors('general.timezone');

        Livewire::actingAs($this->root)->test(General::class)->set('app_name', 'Second name')->call('save');
        Livewire::actingAs($this->root)->test(General::class)->call('revert');
        $this->assertSame('FreeDev Academy', app(SystemSettings::class)->get('general.app_name'));

        $audit = AuditLog::where('action', 'settings.general_updated')->latest('id')->first();
        // assertEquals: MySQL JSON columns do not preserve key order.
        $this->assertEquals(['from' => 'FreeDev Academy', 'to' => 'Second name'], $audit->properties['changes']['general.app_name']);
    }

    public function test_settings_changes_signal_queue_workers_to_restart(): void
    {
        Cache::forget('illuminate:queue:restart');

        Livewire::actingAs($this->root)->test(General::class)->set('app_name', 'Restart check')->call('save')->assertHasNoErrors();

        $this->assertNotNull(Cache::get('illuminate:queue:restart'));
    }

    public function test_smtp_password_is_encrypted_masked_and_never_audited(): void
    {
        $this->fakeTester(true);
        $this->mailForm()->call('save')->assertHasNoErrors();

        $row = SystemSetting::where('key', 'mail.password')->first();
        $this->assertTrue($row->is_encrypted);
        $this->assertStringNotContainsString('smtp-pass-123', $row->getRawOriginal('value'));
        $this->assertSame('smtp-pass-123', app(SystemSettings::class)->get('mail.password'));
        $this->assertTrue(app(SystemSettings::class)->values('mail')['mail.password']); // "is set", never the value

        Livewire::actingAs($this->root)->test(MailPage::class)->assertSet('password', '')->assertDontSee('smtp-pass-123');
        $this->assertStringNotContainsString('smtp-pass-123', AuditLog::pluck('properties')->toJson());

        // Blank password keeps the stored one.
        $this->mailForm('')->set('host', 'smtp2.example.com')->call('save')->assertHasNoErrors();
        $this->assertSame('smtp-pass-123', app(SystemSettings::class)->get('mail.password'));

        app(ConfigurationApplier::class)->apply();
        $this->assertSame('smtp', config('mail.default'));
        $this->assertSame('smtp2.example.com', config('mail.mailers.smtp.host'));
        $this->assertSame('hub@example.com', config('mail.from.address'));
    }

    public function test_failed_connection_test_keeps_previous_configuration(): void
    {
        $this->fakeTester(true);
        $this->mailForm()->call('save');

        $this->fakeTester(false);
        $this->mailForm()->set('host', 'broken.example.com')->call('save')->assertHasErrors('mail.host');

        $this->assertSame('smtp.example.com', app(SystemSettings::class)->get('mail.host'));
    }

    public function test_connection_tests_cannot_target_private_networks(): void
    {
        config(['system.allow_private_network' => false]);
        $guard = app(HostGuard::class);

        foreach (['127.0.0.1', '10.0.0.5', '169.254.169.254', '192.168.1.10', 'localhost'] as $host) {
            try {
                $guard->assertAllowed($host);
                $this->fail("{$host} should be rejected");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }

        $this->mailForm()->set('port', '6379')->call('save')->assertHasErrors('mail.port');
        $this->mailForm()->set('host', 'smtp.example.com/../x')->call('save')->assertHasErrors('mail.host');
    }

    public function test_test_email_and_templates(): void
    {
        Mail::fake();

        Livewire::actingAs($this->root)->test(MailPage::class)
            ->call('editTemplate', 'password_reset')
            ->set('templateSubject', 'Welcome to :app')
            ->set('templateBody', "Hi :name\n\nNo link here")
            ->call('saveTemplate')->assertHasErrors('body')
            ->set('templateBody', "Hi :name,\n\n:url\n\nSee you soon.")
            ->call('saveTemplate')->assertHasNoErrors()
            ->set('recipient', 'ops@example.com')
            ->call('sendTest')->assertHasNoErrors();

        $this->assertSame(1, EmailTemplate::count());
        $this->assertTrue(AuditLog::where('action', 'mail.test_sent')->exists());

        $user = User::factory()->mentee()->create(['name' => 'Ada']);
        $mail = (new ResetPassword('token-123'))->toMail($user);
        $this->assertSame('Welcome to '.config('app.name'), $mail->subject);
        $html = (string) $mail->render();
        $this->assertStringContainsString('Hi Ada,', $html);
        $this->assertStringContainsString('token-123', $html);
    }

    public function test_failed_test_email_is_recorded_without_secrets(): void
    {
        config(['mail.default' => 'smtp', 'mail.mailers.smtp.host' => '203.0.113.1', 'mail.mailers.smtp.port' => 2525, 'mail.mailers.smtp.timeout' => 1, 'mail.mailers.smtp.password' => 'top-secret-pw']);

        Livewire::actingAs($this->root)->test(MailPage::class)->set('recipient', 'ops@example.com')->call('sendTest')->assertHasErrors('recipient');

        $delivery = EmailDelivery::sole();
        $this->assertSame('failed', $delivery->status);
        $this->assertStringNotContainsString('top-secret-pw', (string) $delivery->error);
    }
}
