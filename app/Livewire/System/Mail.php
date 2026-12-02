<?php

namespace App\Livewire\System;

use App\Actions\System\SaveEmailTemplate;
use App\Actions\System\SendTestEmail;
use App\Actions\System\UpdateMailSettings;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Mail\Design\EmailPreviews;
use App\Models\EmailDelivery;
use App\Models\EmailTemplate;
use App\Models\SystemSetting;
use App\Services\System\AuditLogger;
use App\Services\System\MailTester;
use App\Services\System\SystemSettings;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithPagination;

class Mail extends Component
{
    use ConfirmsPassword, WithPagination;

    public bool $enabled = false;

    public string $host = '';

    public string $port = '587';

    public string $encryption = 'tls';

    public string $username = '';

    /** Never pre-filled: blank keeps the stored password. */
    public string $password = '';

    public string $from_address = '';

    public string $from_name = '';

    public string $recipient = '';

    public ?string $testResult = null;

    public bool $testOk = false;

    public string $templateKey = '';

    public string $templateSubject = '';

    public string $templateBody = '';

    /** Email preview (rendered server-side, shown in a sandboxed iframe). */
    #[Locked]
    public string $previewSubject = '';

    #[Locked]
    public string $previewHtml = '';

    #[Locked]
    public string $previewText = '';

    #[Locked]
    public string $previewLocale = '';

    #[Locked]
    public bool $previewIsDraft = false;

    public function mount(SystemSettings $settings): void
    {
        $this->authorize('manage', SystemSetting::class);
        $this->fillForm($settings);
        $this->recipient = Auth::user()->email;
    }

    protected function fillForm(SystemSettings $settings): void
    {
        $v = $settings->values('mail');
        $this->enabled = (bool) $v['mail.enabled'];
        $this->host = (string) $v['mail.host'];
        $this->port = (string) $v['mail.port'];
        $this->encryption = (string) $v['mail.encryption'];
        $this->username = (string) $v['mail.username'];
        $this->from_address = (string) $v['mail.from_address'];
        $this->from_name = (string) $v['mail.from_name'];
        $this->password = '';
    }

    /**
     * @return array<string, mixed>
     */
    protected function input(): array
    {
        return [
            'mail.enabled' => $this->enabled,
            'mail.host' => $this->host ?: null,
            'mail.port' => $this->port === '' ? null : $this->port,
            'mail.encryption' => $this->encryption,
            'mail.username' => $this->username ?: null,
            'mail.password' => $this->password ?: null,
            'mail.from_address' => $this->from_address ?: null,
            'mail.from_name' => $this->from_name ?: null,
        ];
    }

    public function save(UpdateMailSettings $action, SystemSettings $settings): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $action->handle(Auth::user(), $this->input());

        $this->fillForm($settings);
        Flux::toast(__('Mail settings saved.'), variant: 'success');
    }

    /**
     * Tests the values in the form without saving them.
     */
    public function testConnection(MailTester $tester, SystemSettings $settings, AuditLogger $audit): void
    {
        $this->authorize('manage', SystemSetting::class);
        $this->resetErrorBag();
        $this->validate(['host' => ['required', 'string', 'max:255'], 'port' => ['required', 'integer']]);

        $candidate = $this->input();
        $candidate['mail.password'] = $this->password ?: $settings->get('mail.password');
        $result = $tester->test($candidate);

        $this->testOk = $result['ok'];
        $this->testResult = $result['message'];
        $audit->record('mail.connection_tested', null, ['host' => $this->host, 'ok' => $result['ok']]);
    }

    public function sendTest(SendTestEmail $action): void
    {
        $this->authorize('manage', SystemSetting::class);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $this->recipient);

        if ($reason = MailTester::undeliverableReason()) {
            Flux::toast($reason, variant: 'warning');

            return;
        }

        Flux::toast(__('Test email sent to :email.', ['email' => $this->recipient]), variant: 'success');
    }

    public function revert(SystemSettings $settings, AuditLogger $audit): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }

        $changes = $settings->revert('mail', Auth::user());
        $audit->record('settings.mail_reverted', null, ['changes' => $changes]);
        $this->fillForm($settings);
        Flux::toast(__('Previous mail settings restored.'), variant: 'success');
    }

    public function editTemplate(string $key): void
    {
        $this->authorize('manage', SystemSetting::class);
        $definition = EmailTemplate::definitions()[$key] ?? abort(404);
        $template = EmailTemplate::where('key', $key)->first();

        $this->templateKey = $key;
        $this->templateSubject = $template?->subject ?? $definition['subject'];
        $this->templateBody = $template?->body ?? $definition['body'];
        $this->resetValidation();
        Flux::modal('template-form')->show();
    }

    /**
     * Saved template, with sample data.
     */
    public function preview(string $key, EmailPreviews $previews): void
    {
        $this->authorize('manage', SystemSetting::class);
        abort_unless(isset(EmailTemplate::definitions()[$key]), 404);

        $this->showPreview($previews->render($key, Auth::user()), false);
    }

    /**
     * Unsaved edits from the template form: nothing is stored.
     */
    public function previewDraft(EmailPreviews $previews): void
    {
        $this->authorize('manage', SystemSetting::class);
        abort_unless(isset(EmailTemplate::definitions()[$this->templateKey]), 404);
        $this->validate(['templateSubject' => ['required', 'string', 'max:200'], 'templateBody' => ['required', 'string', 'max:5000']]);

        $this->showPreview($previews->render($this->templateKey, Auth::user(), ['subject' => $this->templateSubject, 'body' => $this->templateBody]), true);
    }

    /**
     * The test email as it will be sent (sender's language).
     */
    public function previewTestEmail(EmailPreviews $previews): void
    {
        $this->authorize('manage', SystemSetting::class);

        $this->showPreview($previews->render(EmailTemplate::keyFor('test_email', Auth::user()->locale), Auth::user()), false);
    }

    /**
     * @param  array{subject: string, html: string, text: string, locale: string}  $preview
     */
    protected function showPreview(array $preview, bool $draft): void
    {
        $this->resetErrorBag();
        $this->previewSubject = $preview['subject'];
        $this->previewHtml = $preview['html'];
        $this->previewText = $preview['text'];
        $this->previewLocale = $preview['locale'];
        $this->previewIsDraft = $draft;
        Flux::modal('email-preview')->show();
    }

    public function saveTemplate(SaveEmailTemplate $action): void
    {
        $this->authorize('manage', SystemSetting::class);
        $this->resetErrorBag();

        $action->handle(Auth::user(), $this->templateKey, $this->templateSubject, $this->templateBody);
        Flux::modal('template-form')->close();
        Flux::toast(__('Template saved.'), variant: 'success');
    }

    public function render(SystemSettings $settings): View
    {
        return view('livewire.system.mail', [
            'passwordSet' => $settings->has('mail.password'),
            'canRevert' => $settings->canRevert('mail'),
            'activeMailer' => config('mail.default'),
            'definitions' => EmailTemplate::definitions(),
            'customized' => EmailTemplate::pluck('updated_at', 'key'),
            'deliveries' => EmailDelivery::latest('created_at')->latest('id')->paginate(10),
        ])->title(__('Mail and SMTP'));
    }
}
