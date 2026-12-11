<?php

namespace App\Jobs;

use App\Mail\UserInvitation;
use App\Models\EmailDelivery;
use App\Models\User;
use App\Services\Notifier;
use App\Services\System\AuditLogger;
use App\Services\System\ConfigurationApplier;
use App\Services\System\MailTester;
use App\Services\System\SystemSettings;
use Illuminate\Contracts\Queue\ShouldQueueAfterCommit;
use Illuminate\Foundation\Queue\Queueable;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Password;
use RuntimeException;
use Throwable;

/**
 * Emails an account invitation. Dispatched only after the surrounding transaction commits.
 *
 * The single-use token is created here, at send time, and replaces any previous invitation token:
 * it is never stored in the job payload, the database (only its hash) or the logs.
 * Delivery is recorded only when the SMTP server accepted the message.
 */
class SendUserInvitation implements ShouldQueueAfterCommit
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /** Account deleted before the job ran: drop the job silently. */
    public bool $deleteWhenMissingModels = true;

    public function __construct(public User $user, public ?User $actor = null) {}

    /**
     * Seconds between attempts: transient SMTP errors get two more chances.
     *
     * @return list<int>
     */
    public function backoff(): array
    {
        return [60, 300];
    }

    public function handle(SystemSettings $settings, ConfigurationApplier $configuration, AuditLogger $audit): void
    {
        $user = $this->user->fresh(['roles']);

        // Activated, deactivated or deleted since the invitation was queued: nothing to send.
        if (! $user || ! $user->isPendingActivation() || ! $user->is_active) {
            return;
        }

        // Long-running workers: use the SMTP settings saved since they booted.
        $settings->refresh();
        $configuration->apply();

        if ($reason = MailTester::undeliverableReason()) {
            $this->recordFailure($user, $reason, $audit);

            return;
        }

        $broker = Password::broker('invitations');
        $token = $broker->createToken($user);
        $expiresAt = now()->addMinutes((int) config('auth.passwords.invitations.expire'));

        try {
            Mail::to($user)->locale($user->locale)->send(new UserInvitation($user, $token, $expiresAt));
        } catch (Throwable $e) {
            $broker->deleteToken($user);

            // Retried by the queue; the final failure is recorded by failed(). Credentials are removed first.
            throw new RuntimeException('Invitation email not delivered: '.self::sanitize($e->getMessage()));
        }

        $user->forceFill([
            'invitation_sent_at' => now(),
            'invitation_expires_at' => $expiresAt,
            'invitation_failed_at' => null,
            'invitation_error' => null,
        ])->save();

        $audit->record('users.invitation_sent', $user, ['email' => $user->email, 'mailer' => config('mail.default'), 'expires_at' => $expiresAt->toIso8601String()], $this->actor);
        app(Notifier::class)->invitationDelivery($user, delivered: true);
    }

    public function failed(?Throwable $exception): void
    {
        $user = $this->user->fresh();

        if ($user && $user->isPendingActivation()) {
            $message = $exception?->getMessage() ?? __('Unknown error.');
            $this->recordFailure($user, self::sanitize(str_replace('Invitation email not delivered: ', '', $message)), app(AuditLogger::class));
        }
    }

    private function recordFailure(User $user, string $error, AuditLogger $audit): void
    {
        Password::broker('invitations')->deleteToken($user);

        $user->forceFill(['invitation_failed_at' => now(), 'invitation_error' => mb_substr($error, 0, 255)])->save();

        rescue(fn () => EmailDelivery::create([
            'recipient' => $user->email,
            'subject' => __('Account invitation'),
            'status' => 'failed',
            'error' => mb_substr($error, 0, 255),
            'created_at' => now(),
        ]), report: false);

        $audit->record('users.invitation_failed', $user, ['email' => $user->email, 'error' => $error], $this->actor);
        app(Notifier::class)->invitationDelivery($user, delivered: false);
    }

    private static function sanitize(string $message): string
    {
        return MailTester::sanitize($message, [
            'mail.password' => config('mail.mailers.smtp.password'),
            'mail.username' => config('mail.mailers.smtp.username'),
        ]);
    }
}
