<?php

namespace App\Actions\Users;

use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\SystemSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Provisions an account. The user chooses their own password through the
 * password reset link emailed on creation.
 */
class CreateUser
{
    use UserRules;

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(array $input): User
    {
        $data = Validator::make($input, $this->rules())->validate();

        $user = DB::transaction(function () use ($data) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'locale' => $data['locale'],
                'cohort_id' => $data['cohort_id'] ?? null,
                'password' => Str::password(32),
                'is_active' => true,
            ]);

            $user->syncRoles([$data['role']]);

            return $user;
        });

        if (app(SystemSettings::class)->get('general.invitations_enabled')) {
            Password::broker()->sendResetLink(['email' => $user->email]);
        }

        app(AuditLogger::class)->record('users.created', $user, ['email' => $user->email, 'role' => $data['role']]);

        return $user;
    }
}
