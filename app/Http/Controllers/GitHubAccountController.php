<?php

namespace App\Http\Controllers;

use App\Actions\GitHub\LinkGitHubAccount;
use App\Services\GitHub\GitHubClient;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Verified GitHub identity through the GitHub App's user authorization (OAuth).
 * Only the numeric id and login are kept; the user access token is discarded.
 */
class GitHubAccountController extends Controller
{
    public function connect(Request $request, GitHubClient $client): RedirectResponse
    {
        abort_unless($client->canLinkAccounts(), 404);

        $state = Str::random(40);
        $request->session()->put('github.oauth_state', $state);

        return redirect()->away('https://github.com/login/oauth/authorize?'.http_build_query([
            'client_id' => $client->setting()->config['client_id'],
            'redirect_uri' => route('github.callback'),
            'state' => $state,
            'allow_signup' => 'false',
        ]));
    }

    public function callback(Request $request, GitHubClient $client, LinkGitHubAccount $action): RedirectResponse
    {
        abort_unless($client->canLinkAccounts(), 404);

        $state = (string) $request->session()->pull('github.oauth_state', '');
        $back = redirect()->route('settings.github');

        if ($state === '' || ! hash_equals($state, (string) $request->query('state')) || ! is_string($request->query('code'))) {
            return $back->with('toast', ['text' => __('GitHub authorization failed or was cancelled.'), 'variant' => 'danger']);
        }

        try {
            $setting = $client->setting();
            $token = Http::timeout(15)->acceptJson()->post('https://github.com/login/oauth/access_token', [
                'client_id' => $setting->config['client_id'],
                'client_secret' => $setting->secrets['client_secret'],
                'code' => $request->query('code'),
                'redirect_uri' => route('github.callback'),
            ])->json('access_token');

            $profile = is_string($token) ? Http::timeout(15)->withToken($token)
                ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->get(GitHubClient::API.'/user') : null;
        } catch (Throwable) {
            return $back->with('toast', ['text' => __('GitHub could not be reached.'), 'variant' => 'danger']);
        }

        if (! $profile?->successful() || ! is_int($profile->json('id')) || ! is_string($profile->json('login'))) {
            return $back->with('toast', ['text' => __('GitHub authorization failed or was cancelled.'), 'variant' => 'danger']);
        }

        try {
            $account = $action->handle($request->user(), $profile->json('id'), $profile->json('login'));
        } catch (ValidationException $e) {
            return $back->with('toast', ['text' => $e->getMessage(), 'variant' => 'danger']);
        }

        return $back->with('toast', ['text' => __('GitHub account :login linked.', ['login' => $account->login]), 'variant' => 'success']);
    }
}
