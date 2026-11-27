<?php

namespace App\Services\GitHub;

use App\Models\IntegrationSetting;
use App\Services\System\Integrations;
use Generator;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\Http;

/**
 * GitHub App REST client. The API host is fixed (no SSRF surface); installation tokens are
 * cached encrypted and never logged or returned to callers outside this service.
 */
class GitHubClient
{
    public const API = 'https://api.github.com';

    private ?IntegrationSetting $setting = null;

    public function setting(): ?IntegrationSetting
    {
        return $this->setting ??= IntegrationSetting::where('provider', 'github')->first();
    }

    /**
     * Enabled with App credentials (repository sync and webhooks).
     */
    public function enabled(): bool
    {
        $setting = $this->setting();

        return (bool) $setting?->enabled && filled($setting->config['app_id'] ?? null) && $setting->hasSecret('private_key');
    }

    /**
     * Enabled with OAuth credentials (verified account linking).
     */
    public function canLinkAccounts(): bool
    {
        $setting = $this->setting();

        return (bool) $setting?->enabled && filled($setting->config['client_id'] ?? null) && $setting->hasSecret('client_secret');
    }

    public function installationIdFor(string $fullName): int
    {
        $response = $this->send($this->appRequest(), "/repos/{$fullName}/installation");

        return (int) $response->json('id');
    }

    /**
     * @param  array<string, mixed>  $query
     * @return array<string, mixed>
     */
    public function get(int $installationId, string $path, array $query = []): array
    {
        return (array) $this->send($this->installationRequest($installationId), $path, $query)->json();
    }

    /**
     * Iterates list endpoints following Link headers, up to $maxPages pages.
     *
     * @param  array<string, mixed>  $query
     * @return Generator<int, array<string, mixed>>
     */
    public function paginate(int $installationId, string $path, array $query = [], int $maxPages = 10): Generator
    {
        $url = $path;
        $request = $this->installationRequest($installationId);

        for ($page = 0; $page < $maxPages && $url; $page++) {
            $response = $this->send($request, $url, $page === 0 ? $query : []);

            foreach ((array) $response->json() as $item) {
                yield (array) $item;
            }

            $url = $this->nextLink((string) $response->header('Link'));
        }
    }

    private function appRequest(): PendingRequest
    {
        $setting = $this->setting();
        if (! $this->enabled()) {
            throw new GitHubException(__('The GitHub integration is not enabled.'));
        }

        return $this->base()->withToken(Integrations::githubJwt((string) $setting->config['app_id'], $setting->secrets['private_key']));
    }

    private function installationRequest(int $installationId): PendingRequest
    {
        $key = "github.installation-token.{$installationId}";
        $cached = Cache::get($key);
        $token = $cached ? Crypt::decryptString($cached) : null;

        if (! $token) {
            $response = $this->send($this->appRequest(), "/app/installations/{$installationId}/access_tokens", method: 'post');
            $token = (string) $response->json('token');
            Cache::put($key, Crypt::encryptString($token), now()->addMinutes(50));
        }

        return $this->base()->withToken($token);
    }

    private function base(): PendingRequest
    {
        return Http::timeout(20)->connectTimeout(10)->withHeaders([
            'Accept' => 'application/vnd.github+json',
            'X-GitHub-Api-Version' => '2022-11-28',
            'User-Agent' => 'FreeDev-Hub',
        ]);
    }

    /**
     * @param  array<string, mixed>  $query
     */
    private function send(PendingRequest $request, string $pathOrUrl, array $query = [], string $method = 'get'): Response
    {
        $url = str_starts_with($pathOrUrl, self::API.'/') ? $pathOrUrl : self::API.$pathOrUrl;

        try {
            $response = $method === 'post' ? $request->post($url) : $request->get($url, $query);
        } catch (ConnectionException) {
            throw new GitHubException(__('GitHub could not be reached.'));
        }

        if ($response->successful()) {
            return $response;
        }

        $status = $response->status();

        if (in_array($status, [403, 429], true) && ($response->header('X-RateLimit-Remaining') === '0' || $response->header('Retry-After') !== '')) {
            $reset = (int) $response->header('X-RateLimit-Reset');
            $retry = (int) $response->header('Retry-After') ?: max(60, $reset - time());

            throw new RateLimited(min($retry, 3600));
        }

        throw new GitHubException(match ($status) {
            401 => __('GitHub rejected the App credentials (HTTP 401).'),
            403 => __('The GitHub App lacks permission for this resource (HTTP 403).'),
            404 => __('Not found on GitHub, or the GitHub App is not installed on this repository (HTTP 404).'),
            default => __('GitHub API error (HTTP :status).', ['status' => $status]),
        }, $status);
    }

    /**
     * Follows only "next" links on the fixed API host.
     */
    private function nextLink(string $header): ?string
    {
        if (preg_match('/<([^>]+)>;\s*rel="next"/', $header, $m) && str_starts_with($m[1], self::API.'/')) {
            return $m[1];
        }

        return null;
    }
}
