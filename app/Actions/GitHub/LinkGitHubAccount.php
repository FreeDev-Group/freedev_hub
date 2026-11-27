<?php

namespace App\Actions\GitHub;

use App\Models\GitHubAccount;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Links a GitHub identity proven through OAuth to a platform user. One GitHub account
 * per user and one user per GitHub account.
 */
class LinkGitHubAccount
{
    public function __construct(private AuditLogger $audit) {}

    public function handle(User $user, int $githubId, string $login): GitHubAccount
    {
        return DB::transaction(function () use ($user, $githubId, $login) {
            $owner = GitHubAccount::where('github_id', $githubId)->lockForUpdate()->value('user_id');
            if ($owner && $owner !== $user->id) {
                throw ValidationException::withMessages(['github' => __('This GitHub account is already linked to another user.')]);
            }

            $account = GitHubAccount::updateOrCreate(['user_id' => $user->id], [
                'github_id' => $githubId,
                'login' => mb_substr($login, 0, 100),
                'verified_at' => now(),
            ]);

            $this->audit->record('github.account_linked', $user, ['login' => $account->login], $user);

            return $account;
        });
    }

    public function unlink(User $user): void
    {
        if ($account = $user->githubAccount) {
            $account->delete();
            $this->audit->record('github.account_unlinked', $user, ['login' => $account->login], $user);
        }
    }
}
