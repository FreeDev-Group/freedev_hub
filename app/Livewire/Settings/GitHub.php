<?php

namespace App\Livewire\Settings;

use App\Actions\GitHub\LinkGitHubAccount;
use App\Services\GitHub\GitHubClient;
use App\Services\GitHub\GitHubStats;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class GitHub extends Component
{
    public function unlink(LinkGitHubAccount $action): void
    {
        $action->unlink(Auth::user());
        Flux::toast(__('GitHub account unlinked.'), variant: 'success');
    }

    public function render(GitHubClient $client, GitHubStats $stats): View
    {
        $user = Auth::user()->load('githubAccount');

        return view('livewire.settings.github', [
            'account' => $user->githubAccount,
            'available' => $client->canLinkAccounts(),
            'stats' => $user->githubAccount ? $stats->forUser($user) : null,
        ])->title(__('GitHub'));
    }
}
