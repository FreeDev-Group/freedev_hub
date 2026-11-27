<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Validation\ValidationException;

class SetUserActiveStatus
{
    public function handle(User $actor, User $user, bool $active): void
    {
        if ($user->hasRoleEnum(Role::SuperAdmin)) {
            throw ValidationException::withMessages(['user' => __('Super administrators are managed in System Administration.')]);
        }

        if (! $active) {
            if ($actor->is($user)) {
                throw ValidationException::withMessages(['user' => __('You cannot deactivate your own account.')]);
            }

            $hasActiveMentorship = $user->mentorMentorships()->active()->exists()
                || $user->menteeMentorships()->active()->exists();

            if ($hasActiveMentorship) {
                throw ValidationException::withMessages(['user' => __('End this user’s active mentorships before deactivating the account.')]);
            }
        }

        $user->forceFill(['is_active' => $active])->save();
        app(AuditLogger::class)->record($active ? 'users.reactivated' : 'users.deactivated', $user, [], $actor);
    }
}
