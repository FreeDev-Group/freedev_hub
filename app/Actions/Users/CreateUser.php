<?php

namespace App\Actions\Users;

use App\Jobs\SendUserInvitation;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\SystemSettings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Provisions an organizational account (administrator, mentor or mentee). The account stays pending
 * until the invited person chooses a password from the invitation email; no password is ever emailed.
 */
class CreateUser
{
    use UserRules;

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(array $input, ?User $actor = null): User
    {
        $data = Validator::make($input, $this->rules())->validate();
        $invite = (bool) app(SystemSettings::class)->get('general.invitations_enabled');

        return DB::transaction(function () use ($data, $actor, $invite) {
            $user = User::create([
                'name' => $data['name'],
                'email' => $data['email'],
                'locale' => $data['locale'],
                'cohort_id' => $data['cohort_id'] ?? null,
                // Unusable placeholder until activation; never shown or sent.
                'password' => Str::password(32),
                'is_active' => true,
            ]);

            $user->syncRoles([$data['role']]);

            app(AuditLogger::class)->record('users.created', $user, ['email' => $user->email, 'role' => $data['role']], $actor);

            if ($invite) {
                // Queued only once the transaction has committed (ShouldQueueAfterCommit).
                SendUserInvitation::dispatch($user, $actor);
            }

            return $user;
        });
    }
}
