<?php

namespace App\Actions\Users;

use App\Enums\Role;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class UpdateUser
{
    use UserRules;

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, User $user, array $input): User
    {
        if ($user->hasRoleEnum(Role::SuperAdmin)) {
            throw ValidationException::withMessages(['role' => __('Super administrators are managed in System Administration.')]);
        }

        $data = Validator::make($input, $this->rules($user))->validate();
        $newRole = Role::from($data['role']);
        $currentRole = $user->primaryRole();

        if ($currentRole !== $newRole) {
            $this->ensureRoleCanChange($actor, $user, $currentRole);
        }

        if ($currentRole !== $newRole) {
            app(AuditLogger::class)->record('users.role_changed', $user, ['from' => $currentRole?->value, 'to' => $newRole->value], $actor);
        }

        return DB::transaction(function () use ($user, $data, $newRole) {
            $user->update([
                'name' => $data['name'],
                'email' => $data['email'],
                'locale' => $data['locale'],
                'cohort_id' => $data['cohort_id'] ?? null,
            ]);

            $user->syncRoles([$newRole->value]);

            return $user;
        });
    }

    protected function ensureRoleCanChange(User $actor, User $user, ?Role $currentRole): void
    {
        if ($actor->is($user) && $currentRole === Role::Admin) {
            throw ValidationException::withMessages(['role' => __('You cannot remove your own administrator role.')]);
        }

        $hasActiveMentorship = match ($currentRole) {
            Role::Mentor => $user->mentorMentorships()->active()->exists(),
            Role::Mentee => $user->menteeMentorships()->active()->exists(),
            default => false,
        };

        if ($hasActiveMentorship) {
            throw ValidationException::withMessages(['role' => __('End this user’s active mentorships before changing their role.')]);
        }
    }
}
