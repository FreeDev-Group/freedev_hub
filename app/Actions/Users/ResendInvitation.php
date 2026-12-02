<?php

namespace App\Actions\Users;

use App\Jobs\SendUserInvitation;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

/**
 * Sends a new invitation (the previous link stops working when the new one is issued).
 */
class ResendInvitation
{
    public const MAX_ATTEMPTS = 3;

    public const DECAY_SECONDS = 900;

    public function __construct(protected AuditLogger $audit) {}

    public function handle(User $actor, User $user): void
    {
        if (! $user->is_active || ! $user->isPendingActivation()) {
            throw ValidationException::withMessages(['user' => __('Invitations can only be sent to accounts awaiting activation.')]);
        }

        $key = 'user-invitation:'.$user->id;

        if (RateLimiter::tooManyAttempts($key, self::MAX_ATTEMPTS)) {
            throw ValidationException::withMessages(['user' => __('Too many invitations for :email. Try again in :minutes min.', [
                'email' => $user->email,
                'minutes' => (int) ceil(RateLimiter::availableIn($key) / 60),
            ])]);
        }

        RateLimiter::hit($key, self::DECAY_SECONDS);

        DB::transaction(function () use ($actor, $user) {
            // Back to "pending" until the queued email is accepted (or fails again).
            $user->forceFill(['invitation_failed_at' => null, 'invitation_error' => null, 'invitation_expires_at' => null])->save();
            $this->audit->record('users.invitation_resent', $user, ['email' => $user->email], $actor);
            SendUserInvitation::dispatch($user, $actor);
        });
    }
}
