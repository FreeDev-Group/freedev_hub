<?php

namespace App\Mail\Design;

use App\Enums\NotificationType;
use App\Models\EmailTemplate;
use App\Models\User;
use Carbon\CarbonInterface;

/**
 * Content of every transactional email, built with the design system. Call inside the recipient's locale.
 *
 * Editable text comes from System Administration → Mail; security and expiry notices, information cards
 * and the footer are added here so a customized template can never remove them. `$override`
 * ({subject, body}) previews unsaved template edits.
 */
final class TransactionalEmails
{
    /**
     * @param  array{subject: string, body: string}|null  $override
     */
    public static function invitation(User $user, string $url, CarbonInterface $expiresAt, ?array $override = null): EmailContent
    {
        $app = (string) config('app.name');
        $role = $user->primaryRole()?->label() ?? '—';
        $expires = self::dateTime($expiresAt);

        return EmailContent::fromTemplate(EmailTemplate::keyFor('user_invitation'), [
            ':name' => $user->name, ':role' => $role, ':url' => $url, ':expires' => $expires,
        ], __('Activate my account'), $override)
            ->preheader(__('Your :app account is ready: choose your password to activate it.', ['app' => $app]))
            ->eyebrow(__('Account invitation'))
            ->heading(__('Welcome to :app', ['app' => $app]))
            ->card([
                __('Name') => $user->name,
                __('Role') => $role,
                __('Email address') => $user->email,
                __('Link valid until') => $expires,
            ], __('Your account'))
            ->notice(__('This activation link expires on :date and works only once. After that, ask your administrator for a new invitation.', ['date' => $expires]), 'expiry')
            ->notice(__('We will never ask for your password by email. If you were not expecting this invitation, ignore this email: the account stays inactive.'), 'security')
            ->fallbackLink($url)
            ->footerNote(__('You received this email because an administrator created an account for you on :app.', ['app' => $app]));
    }

    /**
     * Password reset and set-password links (also used for super administrator accounts).
     *
     * @param  array{subject: string, body: string}|null  $override
     */
    public static function passwordReset(User $user, string $url, int $minutes, ?array $override = null): EmailContent
    {
        $app = (string) config('app.name');

        return EmailContent::fromTemplate(EmailTemplate::keyFor('password_reset'), [
            ':name' => $user->name, ':url' => $url, ':expires' => (string) $minutes,
        ], __('Choose a new password'), $override)
            ->preheader(__('Choose a new password for your :app account.', ['app' => $app]))
            ->eyebrow(__('Password reset'))
            ->heading(__('Choose a new password'))
            ->notice(trans_choice('This link expires in :count minute and works only once.|This link expires in :count minutes and works only once.', $minutes), 'expiry')
            ->notice(__('If you did not request this email, you can ignore it: your password stays unchanged. We will never ask for your password by email.'), 'security')
            ->fallbackLink($url)
            ->footerNote(__('You received this email because a password link was requested for your :app account.', ['app' => $app]));
    }

    /**
     * SMTP test email: shows which configuration sent it (no credentials).
     *
     * @param  array{subject: string, body: string}|null  $override
     */
    public static function smtpTest(User $actor, ?array $override = null): EmailContent
    {
        $mailer = (string) config('mail.default');

        return EmailContent::fromTemplate(EmailTemplate::keyFor('test_email'), [':name' => $actor->name], null, $override)
            ->preheader(__('Your SMTP configuration can send email.'))
            ->eyebrow(__('SMTP test'))
            ->heading(__('Email delivery works'))
            ->status(__('Message delivered'), 'success')
            ->card([
                __('Mailer') => $mailer,
                __('Server') => $mailer === 'smtp' ? config('mail.mailers.smtp.host').':'.config('mail.mailers.smtp.port') : null,
                __('Sender') => config('mail.from.address'),
                __('Sent at') => self::dateTime(now()),
            ], __('Configuration'))
            ->footerNote(__('Sent from System Administration → Mail by :name.', ['name' => $actor->name]));
    }

    /**
     * Workflow notifications (assignments, reviews, evaluations, deadline reminders).
     *
     * @param  array<string, string|null>  $details
     * @param  array{label: string, tone: string}|null  $status
     */
    public static function workflow(User $recipient, NotificationType $kind, string $title, string $body, string $url, array $details = [], ?array $status = null): EmailContent
    {
        $app = (string) config('app.name');
        $email = EmailContent::make($title)
            ->preheader($body)
            ->eyebrow($kind->emailLabel())
            ->heading($title)
            ->text(__('Hello :name,', ['name' => $recipient->name]))
            ->text($body);

        if ($status) {
            $email->status($status['label'], $status['tone']);
        }

        return $email->card($details)
            ->button(__('Open in :app', ['app' => $app]), $url)
            ->footerNote(
                __('You receive this email because email notifications for “:type” are turned on.', ['type' => $kind->label()]),
                route('settings.notifications'),
            );
    }

    /**
     * Absolute date and time in the platform timezone, formatted for the current locale.
     */
    public static function dateTime(CarbonInterface $at): string
    {
        $timezone = (string) config('app.timezone');

        return $at->copy()->setTimezone($timezone)->locale(app()->getLocale())->isoFormat('LLLL').' ('.$timezone.')';
    }

    public static function date(?CarbonInterface $at): ?string
    {
        return $at?->copy()->locale(app()->getLocale())->isoFormat('LL');
    }
}
