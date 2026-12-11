<?php

namespace App\Actions\Users;

use App\Actions\Fortify\PasswordValidationRules;
use App\Models\User;
use App\Services\Notifier;
use App\Services\System\AuditLogger;
use Illuminate\Auth\Passwords\PasswordBroker;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Completes an invitation: the "invitations" password broker checks the hashed, expiring token and
 * deletes it once the password is set, so a link works exactly once.
 */
class ActivateAccount
{
    use PasswordValidationRules;

    public function __construct(protected AuditLogger $audit) {}

    /**
     * The pending account an invitation link refers to, or null when the link is invalid, expired or used.
     */
    public function pendingUser(string $email, #[\SensitiveParameter] string $token): ?User
    {
        $user = User::where('email', Str::lower($email))->first();

        if (! $user || ! $user->is_active || ! $user->isPendingActivation()) {
            return null;
        }

        if ($user->invitation_expires_at?->isPast() || ! $this->broker()->tokenExists($user, $token)) {
            return null;
        }

        return $user;
    }

    /**
     * @param  array<string, mixed>  $input  email, token, password, password_confirmation
     */
    public function handle(array $input): User
    {
        Validator::make($input, [
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
            'password' => $this->passwordRules(),
        ])->validate();

        $user = $this->pendingUser((string) $input['email'], (string) $input['token'])
            ?? throw ValidationException::withMessages(['password' => __('This invitation link is invalid, has expired or has already been used.')]);

        $status = $this->broker()->reset(
            ['email' => $user->email, 'token' => $input['token'], 'password' => $input['password']],
            function (User $user, string $password) {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    'activated_at' => now(),
                    'invitation_expires_at' => null,
                    'invitation_failed_at' => null,
                    'invitation_error' => null,
                ])->save();
            },
        );

        if ($status !== PasswordBroker::PASSWORD_RESET) {
            throw ValidationException::withMessages(['password' => __('This invitation link is invalid, has expired or has already been used.')]);
        }

        $user->refresh();
        $this->audit->record('users.activated', $user, ['email' => $user->email], $user);
        app(Notifier::class)->accountActivated($user);

        return $user;
    }

    private function broker(): PasswordBroker
    {
        return Password::broker('invitations');
    }
}
