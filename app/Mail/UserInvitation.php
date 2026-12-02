<?php

namespace App\Mail;

use App\Mail\Design\EmailContent;
use App\Mail\Design\TransactionalEmails;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/**
 * Account invitation, sent by SendUserInvitation (already queued: this mailable is sent synchronously
 * and never serialized, so the raw token only exists in the delivered message).
 * Rendered by the email design system in the recipient's locale.
 */
class UserInvitation extends Mailable
{
    /** @var array<string, EmailContent> content per locale */
    private array $content = [];

    public function __construct(
        public User $user,
        #[\SensitiveParameter] private string $token,
        public CarbonInterface $expiresAt,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: $this->email()->subject);
    }

    public function content(): Content
    {
        return new Content(view: EmailContent::HTML_VIEW, text: EmailContent::TEXT_VIEW, with: $this->email()->viewData());
    }

    public function activationUrl(): string
    {
        return url(route('invitation.show', ['token' => $this->token, 'email' => $this->user->email], false));
    }

    private function email(): EmailContent
    {
        return $this->content[app()->getLocale()] ??= TransactionalEmails::invitation($this->user, $this->activationUrl(), $this->expiresAt);
    }
}
