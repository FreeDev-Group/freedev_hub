<?php

namespace Tests\Feature\Mail;

use App\Actions\Notifications\SendDeadlineReminders;
use App\Actions\System\SaveEmailTemplate;
use App\Actions\System\SendTestEmail;
use App\Enums\NotificationType;
use App\Enums\WorkStatus;
use App\Jobs\SendUserInvitation;
use App\Livewire\System\Mail as MailPage;
use App\Mail\Design\EmailContent;
use App\Mail\Design\EmailPreviews;
use App\Mail\Design\TransactionalEmails;
use App\Mail\UserInvitation;
use App\Models\AuditLog;
use App\Models\EmailDelivery;
use App\Models\EmailTemplate;
use App\Models\Project;
use App\Models\Task;
use App\Models\User;
use App\Services\Notifier;
use App\Services\System\SystemSettings;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Livewire\Livewire;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

/**
 * The shared email design system: structure and client compatibility, every email type,
 * localization, links, template customization and the administration preview.
 */
class EmailDesignSystemTest extends TestCase
{
    use RefreshDatabase;

    /** The last message handed to the "array" mailer (phpunit.xml: MAIL_MAILER=array). */
    private function lastEmail(): Email
    {
        $sent = app('mailer')->getSymfonyTransport()->messages();
        $this->assertGreaterThan(0, $sent->count(), 'No email was sent.');

        return $sent->last()->getOriginalMessage();
    }

    /**
     * Structure every email must have, whatever its content.
     */
    private function assertDesignSystem(string $html, ?string $text = null): void
    {
        $this->assertStringContainsString('<!DOCTYPE html>', $html);
        $this->assertStringContainsString('role="presentation"', $html);
        $this->assertStringContainsString('max-width:600px', $html);
        $this->assertStringContainsString('<table role="presentation" width="600"', $html, 'Fixed-width container for Outlook.');
        $this->assertStringContainsString('#2563eb', $html, 'Brand accent color.');
        $this->assertStringContainsString('class="fd-body"', $html, 'Content card of the shared layout.');
        $this->assertStringContainsString('https://freedev.dev', $html);
        $this->assertDoesNotMatchRegularExpression('/<script\b|<link\b|javascript:|<form\b|<iframe\b/i', $html);
        $this->assertDoesNotMatchRegularExpression('/\b(class|style)="[^"]*\b(flex|grid)\b/i', $html, 'No layout CSS unsupported by email clients.');

        // Images and links are absolute.
        preg_match_all('/\s(?:href|src)="([^"]+)"/', $html, $m);
        $this->assertNotEmpty($m[1]);
        foreach ($m[1] as $url) {
            $this->assertMatchesRegularExpression('#^https?://#', html_entity_decode($url), "Relative URL: {$url}");
        }

        if ($text !== null) {
            $this->assertDoesNotMatchRegularExpression('/<[a-z][^>]*>/i', $text, 'The plain-text part contains HTML.');
            $this->assertStringContainsString(config('app.name'), $text);
        }
    }

    public function test_every_email_type_uses_the_shared_layout(): void
    {
        $user = User::factory()->mentee()->create(['name' => 'Kevin Mukendi']);
        $emails = [
            TransactionalEmails::invitation($user, 'https://hub.freedev.dev/invitation/x?email=k', now()->addDay()),
            TransactionalEmails::passwordReset($user, 'https://hub.freedev.dev/reset-password/x', 60),
            TransactionalEmails::smtpTest($user),
        ];
        foreach (NotificationType::cases() as $kind) {
            $emails[] = TransactionalEmails::workflow($user, $kind, 'Title', 'Body', 'https://hub.freedev.dev/x', ['Project' => 'Hub'], ['label' => 'Status', 'tone' => 'success']);
        }

        foreach ($emails as $email) {
            $this->assertDesignSystem($email->render(), $email->renderText());
            $this->assertNotSame('', $email->subject);
        }
    }

    public function test_links_and_images_use_the_https_application_url(): void
    {
        URL::forceRootUrl('https://hub.freedev.dev');
        URL::forceScheme('https');
        $user = User::factory()->mentor()->create();

        $html = TransactionalEmails::workflow($user, NotificationType::TaskAssigned, 'New task', 'Body', route('dashboard'))->render();

        preg_match_all('/\s(?:href|src)="([^"]+)"/', $html, $m);
        foreach ($m[1] as $url) {
            $this->assertMatchesRegularExpression('#^https://#', $url);
        }
        $this->assertStringContainsString('src="https://hub.freedev.dev/images/email/logo.png"', $html);
        $this->assertStringContainsString('href="https://hub.freedev.dev/settings/notifications"', $html);
        $this->assertFileExists(public_path('images/email/logo.png'));
    }

    public function test_the_uploaded_platform_logo_is_used_when_configured(): void
    {
        app(SystemSettings::class)->update('general', ['general.logo_path' => 'branding/logo.png'], null);

        $html = TransactionalEmails::smtpTest(User::factory()->create())->render();

        $this->assertStringContainsString(route('branding.logo').'?v=', $html);
        $this->assertStringNotContainsString('images/email/logo.png', $html);
    }

    public function test_invitation_email_content_in_english_and_french(): void
    {
        $user = User::factory()->mentor()->pendingActivation()->create(['name' => 'Fatou Ndiaye', 'locale' => 'fr']);
        $expires = now()->addHours(24);
        $mail = (new UserInvitation($user, 'secret-token', $expires))->locale('en');

        $html = $mail->render();
        $this->assertDesignSystem($html);
        foreach (['Welcome to '.config('app.name'), 'Fatou Ndiaye', 'Mentor', 'Activate my account', 'secret-token', TransactionalEmails::dateTime($expires), 'Security', 'Expiration', 'We will never ask for your password'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringContainsString('v:roundrect', $html, 'Bulletproof button for Outlook.');

        $html = (new UserInvitation($user, 'secret-token', $expires))->locale('fr')->render();
        foreach (['Bienvenue sur '.config('app.name'), 'Activer mon compte', 'Sécurité', 'Lien valide jusqu’au', 'Nous ne vous demanderons jamais', 'Ceci est un message automatique'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertStringContainsString('lang="fr"', $html);
    }

    public function test_invitation_is_sent_with_html_and_plain_text_parts_in_the_recipient_language(): void
    {
        $user = User::factory()->mentee()->pendingActivation()->create(['locale' => 'fr']);

        Mail::to($user)->send(new UserInvitation($user, 'tok-123', now()->addDay()));

        $email = $this->lastEmail();
        $this->assertSame('Invitation à rejoindre '.config('app.name'), $email->getSubject());
        $this->assertStringContainsString('Activer mon compte', $email->getHtmlBody());
        $this->assertStringContainsString('Activer mon compte', $email->getTextBody());
        $this->assertStringContainsString('/invitation/tok-123', $email->getTextBody());

        // The delivery log keeps no body, so never the token.
        $this->assertFalse(EmailDelivery::where('subject', 'like', '%tok-123%')->orWhere('error', 'like', '%tok-123%')->exists());
    }

    public function test_password_reset_email_follows_the_recipient_language(): void
    {
        $user = User::factory()->mentee()->create(['name' => 'Ada', 'locale' => 'fr']);

        $user->sendPasswordResetNotification('reset-token');

        $email = $this->lastEmail();
        $this->assertSame('Choisissez votre mot de passe '.config('app.name'), $email->getSubject());
        $this->assertDesignSystem($email->getHtmlBody(), $email->getTextBody());
        $this->assertStringContainsString('Bonjour Ada', $email->getHtmlBody());
        $this->assertStringContainsString('Ce lien expire dans 60 minutes', $email->getHtmlBody());
        $this->assertStringContainsString(url('/reset-password/reset-token'), $email->getTextBody());
    }

    public function test_workflow_notifications_include_details_status_and_preferences(): void
    {
        $mentee = User::factory()->mentee()->create(['name' => 'Kevin', 'locale' => 'en', 'notification_preferences' => [NotificationType::DeadlineReminder->value => ['mail' => true, 'database' => true]]]);
        $project = Project::factory()->create(['name' => 'Hub API']);
        Task::factory()->assignedTo($mentee)->create(['project_id' => $project->id, 'title' => 'Write the docs', 'due_on' => today()->addDay(), 'status' => WorkStatus::InProgress]);

        $this->assertSame(1, app(SendDeadlineReminders::class)->handle());

        $email = $this->lastEmail();
        $html = $email->getHtmlBody();
        $this->assertSame('Due tomorrow: Write the docs', $email->getSubject());
        $this->assertDesignSystem($html, $email->getTextBody());
        foreach (['Deadline reminder', 'Due tomorrow', 'Hub API', 'Write the docs', 'Hello Kevin', 'Open in '.config('app.name'), 'Manage email notifications', route('settings.notifications')] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }

        // In-app notifications are unchanged by the email details.
        $keys = array_keys($mentee->notifications()->first()->data);
        sort($keys);
        $this->assertSame(['action_required', 'body', 'category', 'kind', 'subject', 'title', 'url'], $keys);
    }

    public function test_review_decisions_are_emailed_in_french_with_their_status(): void
    {
        $mentee = User::factory()->mentee()->create(['name' => 'Awa', 'locale' => 'fr', 'notification_preferences' => [NotificationType::SubmissionReviewed->value => ['mail' => true, 'database' => true]]]);

        app(Notifier::class)->send($mentee, NotificationType::SubmissionReviewed, fn () => [
            __('Changes requested: :title', ['title' => 'API']),
            __(':name asked for changes to your work.', ['name' => 'Julien']),
            [__('Work') => 'API', __('Reviewer') => 'Julien', __('Feedback') => 'Ajoutez des tests.'],
            ['label' => __('Changes requested'), 'tone' => 'warning'],
        ], url('/projects/1'));

        $html = $this->lastEmail()->getHtmlBody();
        foreach (['Décision de revue', 'Bonjour Awa', 'Ajoutez des tests.', 'Gérer les notifications par e-mail', '#fffbeb'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
    }

    public function test_smtp_test_email_has_both_parts_and_no_credentials(): void
    {
        config(['mail.mailers.smtp.password' => 'smtp-secret']);
        $root = User::factory()->superAdmin()->create(['name' => 'Sam Root', 'locale' => 'fr']);

        app(SendTestEmail::class)->handle($root, 'ops@example.test');

        $email = $this->lastEmail();
        $this->assertSame('E-mail de test '.config('app.name'), $email->getSubject());
        $this->assertDesignSystem($email->getHtmlBody(), $email->getTextBody());
        $this->assertStringContainsString('Message distribué', $email->getHtmlBody());
        $this->assertStringNotContainsString('smtp-secret', $email->getHtmlBody().$email->getTextBody());
    }

    public function test_customized_templates_keep_the_mandatory_notices(): void
    {
        $root = User::factory()->superAdmin()->create();
        app(SaveEmailTemplate::class)->handle($root, 'user_invitation_en', 'Join us, :name', "Hi :name!\n\n:url");
        $user = User::factory()->admin()->pendingActivation()->create(['name' => 'Lina']);

        $html = (new UserInvitation($user, 'tok', now()->addDay()))->locale('en')->render();

        $this->assertStringContainsString('Hi Lina!', $html);
        $this->assertStringNotContainsString('An administrator has created an account', $html);
        foreach (['Activate my account', 'Administrator', 'Expiration', 'Security', 'Your account'] as $expected) {
            $this->assertStringContainsString($expected, $html);
        }
        $this->assertSame('Join us, Lina', (new UserInvitation($user, 'tok', now()->addDay()))->locale('en')->envelope()->subject);
    }

    public function test_existing_english_customizations_still_apply(): void
    {
        // Rows saved before localization use the original keys.
        EmailTemplate::create(['key' => 'password_reset', 'subject' => 'Legacy :app subject', 'body' => "Legacy body :name\n\n:url"]);
        $en = User::factory()->create(['name' => 'Ana', 'locale' => 'en']);
        $fr = User::factory()->create(['name' => 'Léa', 'locale' => 'fr']);

        $en->sendPasswordResetNotification('t1');
        $this->assertSame('Legacy '.config('app.name').' subject', $this->lastEmail()->getSubject());

        $fr->sendPasswordResetNotification('t2');
        $this->assertSame('Choisissez votre mot de passe '.config('app.name'), $this->lastEmail()->getSubject());
    }

    public function test_administrators_preview_saved_and_unsaved_templates_without_side_effects(): void
    {
        Mail::fake();
        $root = User::factory()->superAdmin()->create(['name' => 'Sam Root']);
        session()->put('auth.password_confirmed_at', time());

        $page = Livewire::actingAs($root)->test(MailPage::class)
            ->call('preview', 'user_invitation_fr')
            ->assertSet('previewLocale', 'fr')
            ->assertSet('previewIsDraft', false)
            ->assertSee('Sample data');

        $html = $page->get('previewHtml');
        $this->assertDesignSystem($html);
        $this->assertStringContainsString('Activer mon compte', $html);
        $this->assertStringContainsString(EmailPreviews::SAMPLE_TOKEN, $html);
        $this->assertStringContainsString('avec le rôle Mentor', $html);
        $this->assertStringContainsString('Activer mon compte', $page->get('previewText'));

        // Unsaved edits are previewed, not stored.
        $page->call('editTemplate', 'password_reset')
            ->set('templateSubject', 'Draft subject for :name')
            ->set('templateBody', "Draft body for :name.\n\n:url")
            ->call('previewDraft')
            ->assertHasNoErrors()
            ->assertSet('previewIsDraft', true)
            ->assertSet('previewSubject', 'Draft subject for Sam Root');
        $this->assertStringContainsString('Draft body for Sam Root.', $page->get('previewHtml'));
        $this->assertStringContainsString('Choose a new password', $page->get('previewText'));

        $page->set('templateBody', '')->call('previewDraft')->assertHasErrors('templateBody');

        $page->call('previewTestEmail')->assertHasNoErrors();
        $this->assertStringContainsString('Email delivery works', $page->get('previewHtml'));
        $page->call('preview', 'unknown_template')->assertNotFound();

        $this->assertSame(0, EmailTemplate::count());
        $this->assertSame(0, EmailDelivery::count());
        $this->assertSame(0, DB::table('user_invitation_tokens')->count());
        Mail::assertNothingSent();
    }

    public function test_preview_is_restricted_to_super_administrators(): void
    {
        $admin = User::factory()->admin()->create();

        $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
            ->get(route('system.mail'))->assertForbidden();
    }

    public function test_tokens_are_not_written_to_audit_logs_or_delivery_history(): void
    {
        Mail::fake();
        app(SystemSettings::class)->update('mail', ['mail.enabled' => true, 'mail.host' => 'smtp.freedev.test', 'mail.port' => 587, 'mail.encryption' => 'tls', 'mail.from_address' => 'hub@freedev.test'], null);
        $user = User::factory()->mentee()->pendingActivation()->create();

        app()->call([new SendUserInvitation($user), 'handle']);

        $sent = Mail::sent(UserInvitation::class)->first();
        preg_match('#/invitation/([^?]+)#', $sent->activationUrl(), $m);
        $token = $m[1];
        $this->assertNotEmpty($token);
        $this->assertFalse(AuditLog::where('properties', 'like', "%{$token}%")->exists());
        $this->assertFalse(EmailDelivery::where('subject', 'like', "%{$token}%")->exists());
        $this->assertStringNotContainsString($token, (string) @file_get_contents(storage_path('logs/laravel.log')));
    }

    public function test_content_builder_skips_empty_card_rows(): void
    {
        $email = EmailContent::make('Subject')->card(['A' => 'value', 'B' => null, 'C' => '']);

        $this->assertSame(['A' => 'value'], $email->blocks[0]['rows']);
        $this->assertSame([], EmailContent::make('S')->card(['B' => null])->blocks);
    }
}
