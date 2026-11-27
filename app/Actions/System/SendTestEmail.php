<?php

namespace App\Actions\System;

use App\Models\EmailDelivery;
use App\Models\User;
use App\Providers\AppServiceProvider;
use App\Services\System\AuditLogger;
use App\Services\System\MailTester;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Sends the "SMTP test email" template with the active mail configuration.
 */
class SendTestEmail
{
    public function __construct(protected AuditLogger $audit) {}

    public function handle(User $actor, string $recipient): void
    {
        Validator::make(['recipient' => $recipient], ['recipient' => ['required', 'email', 'max:255']])->validate();

        $message = AppServiceProvider::templatedMail('test_email', $actor);

        try {
            Mail::html((string) $message->render(), fn ($mail) => $mail->to($recipient)->subject($message->subject));
        } catch (Throwable $e) {
            $error = MailTester::sanitize($e->getMessage(), ['mail.password' => config('mail.mailers.smtp.password'), 'mail.username' => config('mail.mailers.smtp.username')]);
            EmailDelivery::create(['recipient' => $recipient, 'subject' => $message->subject, 'status' => 'failed', 'error' => $error, 'created_at' => now()]);
            $this->audit->record('mail.test_failed', null, ['recipient' => $recipient], $actor);

            throw ValidationException::withMessages(['recipient' => __('The test email could not be sent: :error', ['error' => $error])]);
        }

        $this->audit->record('mail.test_sent', null, ['recipient' => $recipient, 'mailer' => config('mail.default')], $actor);
    }
}
