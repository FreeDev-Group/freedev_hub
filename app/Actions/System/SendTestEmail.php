<?php

namespace App\Actions\System;

use App\Mail\Design\EmailContent;
use App\Mail\Design\TransactionalEmails;
use App\Models\EmailDelivery;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\MailTester;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Traits\Localizable;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends the "SMTP test email" template with the active mail configuration.
 */
class SendTestEmail
{
    use Localizable;

    public function __construct(protected AuditLogger $audit) {}

    public function handle(User $actor, string $recipient): void
    {
        Validator::make(['recipient' => $recipient], ['recipient' => ['required', 'email', 'max:255']])->validate();

        try {
            // HTML and plain-text parts from the email design system, in the sender's language.
            $this->withLocale($actor->locale, function () use ($actor, $recipient) {
                $email = TransactionalEmails::smtpTest($actor);
                Mail::send([EmailContent::HTML_VIEW, EmailContent::TEXT_VIEW], $email->viewData(), fn ($mail) => $mail->to($recipient)->subject($email->subject));
            });
        } catch (Throwable $e) {
            $error = MailTester::sanitize($e->getMessage(), ['mail.password' => config('mail.mailers.smtp.password'), 'mail.username' => config('mail.mailers.smtp.username')]);
            EmailDelivery::create(['recipient' => $recipient, 'subject' => __('SMTP test email'), 'status' => 'failed', 'error' => $error, 'created_at' => now()]);
            $this->audit->record('mail.test_failed', null, ['recipient' => $recipient], $actor);

            throw ValidationException::withMessages(['recipient' => __('The test email could not be sent: :error', ['error' => $error])]);
        }

        $this->audit->record('mail.test_sent', null, ['recipient' => $recipient, 'mailer' => config('mail.default')], $actor);
    }
}
