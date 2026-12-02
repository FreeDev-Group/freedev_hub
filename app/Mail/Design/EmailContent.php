<?php

namespace App\Mail\Design;

use App\Models\EmailTemplate;
use App\Services\System\SystemSettings;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\View;
use Throwable;

/**
 * Content of a transactional email, rendered by the shared design system
 * (resources/views/mail/transactional*.blade.php and components/email/*).
 *
 * Every email (invitations, password resets, workflow notifications, SMTP tests) is built from these
 * blocks, so the HTML and plain-text versions always stay consistent. Build it inside the recipient's
 * locale: labels are translated when added.
 */
class EmailContent
{
    public const HTML_VIEW = 'mail.transactional';

    public const TEXT_VIEW = 'mail.transactional-text';

    public const WEBSITE = 'https://freedev.dev';

    public string $subject = '';

    public ?string $preheader = null;

    public ?string $eyebrow = null;

    public ?string $heading = null;

    /** @var list<array<string, mixed>> */
    public array $blocks = [];

    public ?string $footerNote = null;

    public ?string $preferencesUrl = null;

    public static function make(string $subject = ''): self
    {
        return (new self)->subject($subject);
    }

    /**
     * Builds the body from an editable template (System Administration → Mail). A paragraph that is
     * exactly the :url placeholder becomes the call-to-action button.
     *
     * @param  array<string, string>  $replace
     * @param  array{subject: string, body: string}|null  $override  unsaved text, for previews
     */
    public static function fromTemplate(string $key, array $replace, ?string $actionLabel = null, ?array $override = null): self
    {
        $replace += [':app' => (string) config('app.name')];
        $url = $replace[':url'] ?? null;

        try {
            $rendered = $override !== null
                ? EmailTemplate::split(strtr($override['subject'], $replace), strtr($override['body'], $replace))
                : EmailTemplate::render($key, $replace);
        } catch (Throwable) {
            // Database unavailable: fall back to the built-in default text.
            $definition = EmailTemplate::definitions()[$key];
            $rendered = EmailTemplate::split(strtr($definition['subject'], $replace), strtr($definition['body'], $replace));
        }

        $email = self::make($rendered['subject']);

        foreach ($rendered['paragraphs'] as $paragraph) {
            $url !== null && $paragraph === $url
                ? $email->button($actionLabel ?? __('Open :app', ['app' => config('app.name')]), $url)
                : $email->text($paragraph);
        }

        return $email;
    }

    public function subject(string $subject): self
    {
        $this->subject = $subject;

        return $this;
    }

    /** Short summary shown by mail clients next to the subject (hidden in the body). */
    public function preheader(?string $text): self
    {
        $this->preheader = $text;

        return $this;
    }

    /** Small label above the heading, e.g. "Task assignment". */
    public function eyebrow(?string $text): self
    {
        $this->eyebrow = $text;

        return $this;
    }

    public function heading(?string $text): self
    {
        $this->heading = $text;

        return $this;
    }

    public function text(string $text): self
    {
        return $this->block('text', ['text' => $text]);
    }

    public function button(string $label, string $url): self
    {
        return $this->block('button', ['label' => $label, 'url' => $url]);
    }

    /**
     * @param  array<string, string|null>  $rows  label => value (empty values are skipped)
     */
    public function card(array $rows, ?string $title = null): self
    {
        $rows = array_filter($rows, fn ($value) => $value !== null && $value !== '');

        return $rows === [] ? $this : $this->block('card', ['rows' => $rows, 'title' => $title]);
    }

    /**
     * @param  'success'|'warning'|'danger'|'info'|'neutral'  $tone
     */
    public function status(string $label, string $tone = 'info'): self
    {
        return $this->block('status', ['label' => $label, 'tone' => $tone]);
    }

    /**
     * @param  'security'|'expiry'|'info'  $kind
     */
    public function notice(string $text, string $kind = 'info'): self
    {
        return $this->block('notice', ['text' => $text, 'kind' => $kind]);
    }

    /** "If the button does not work" link, shown in small print. */
    public function fallbackLink(string $url): self
    {
        return $this->block('fallback', ['url' => $url]);
    }

    /** Why the recipient receives this email (footer). */
    public function footerNote(?string $text, ?string $preferencesUrl = null): self
    {
        $this->footerNote = $text;
        $this->preferencesUrl = $preferencesUrl;

        return $this;
    }

    /**
     * @return array<string, mixed>
     */
    public function viewData(): array
    {
        return [
            'email' => $this,
            'brand' => self::branding(),
            'locale' => str_replace('_', '-', app()->getLocale()),
        ];
    }

    public function render(): string
    {
        return View::make(self::HTML_VIEW, $this->viewData())->render();
    }

    public function renderText(): string
    {
        return View::make(self::TEXT_VIEW, $this->viewData())->render();
    }

    /**
     * For notifications: HTML and plain-text parts from the design system.
     */
    public function toMailMessage(): MailMessage
    {
        return (new MailMessage)->subject($this->subject)->view([self::HTML_VIEW, self::TEXT_VIEW], $this->viewData());
    }

    /**
     * Branding from System Administration → General: name and uploaded logo (PNG/JPEG/WebP), else the
     * built-in mark. URLs are absolute (APP_URL, HTTPS in production).
     *
     * @return array{name: string, logo: string, url: string, website: string}
     */
    public static function branding(): array
    {
        $logoPath = rescue(fn () => app(SystemSettings::class)->get('general.logo_path'), null, report: false);

        return [
            'name' => (string) config('app.name'),
            'logo' => $logoPath
                ? route('branding.logo', ['v' => substr(md5((string) $logoPath), 0, 8)])
                : url('images/email/logo.png'),
            'url' => url('/'),
            'website' => self::WEBSITE,
        ];
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private function block(string $type, array $data): self
    {
        $this->blocks[] = ['type' => $type] + $data;

        return $this;
    }
}
