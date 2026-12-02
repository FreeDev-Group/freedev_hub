<?php

namespace App\Actions\System;

use App\Enums\Locale;
use App\Enums\Role;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Super administrator accounts. There is always at least one active super administrator.
 */
class ManageSuperAdmins
{
    public function __construct(protected AuditLogger $audit) {}

    public function invite(User $actor, string $name, string $email): User
    {
        $data = Validator::make(compact('name', 'email'), [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'lowercase', 'email', 'max:255', Rule::unique(User::class)],
        ])->validate();

        $user = DB::transaction(function () use ($data) {
            // Super administrators keep their own provisioning (set-password link); not the invitation workflow.
            $user = User::forceCreate([
                'name' => $data['name'], 'email' => $data['email'], 'locale' => Locale::English->value,
                'password' => Str::password(32), 'is_active' => true, 'activated_at' => now(),
            ]);
            $user->syncRoles([Role::SuperAdmin->value]);

            return $user;
        });

        Password::broker()->sendResetLink(['email' => $user->email]);
        $this->audit->record('security.super_admin_invited', $user, ['email' => $user->email], $actor);

        return $user;
    }

    public function setActive(User $actor, User $user, bool $active): void
    {
        if (! $user->hasRoleEnum(Role::SuperAdmin)) {
            throw ValidationException::withMessages(['user' => __('This account is not a super administrator.')]);
        }

        if (! $active && $actor->is($user)) {
            throw ValidationException::withMessages(['user' => __('You cannot deactivate your own account.')]);
        }

        DB::transaction(function () use ($user, $active) {
            if (! $active) {
                $others = User::role(Role::SuperAdmin->value)->where('is_active', true)->whereKeyNot($user->id)->lockForUpdate()->count();

                if ($others === 0) {
                    throw ValidationException::withMessages(['user' => __('The last active super administrator cannot be deactivated.')]);
                }

                DB::table('sessions')->where('user_id', $user->id)->delete();
            }

            $user->forceFill(['is_active' => $active])->save();
        });

        $this->audit->record($active ? 'security.super_admin_reactivated' : 'security.super_admin_deactivated', $user, [], $actor);
    }
}
