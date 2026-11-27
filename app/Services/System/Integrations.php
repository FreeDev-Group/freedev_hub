<?php

namespace App\Services\System;

use App\Enums\HealthStatus;
use App\Models\IntegrationSetting;
use App\Models\SystemHealthCheck;
use Illuminate\Support\Facades\Http;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Registry of external integrations and their connection checks.
 * Endpoints are fixed in code (no user-supplied URLs), which prevents SSRF.
 */
class Integrations
{
    /**
     * @return array<string, array{label: string, description: string, fields: array<string, array{label: string, secret: bool, rules: list<mixed>, multiline?: bool}>}>
     */
    public static function definitions(): array
    {
        return [
            'github' => [
                'label' => 'GitHub App',
                'description' => __('Repository, commit, issue and pull request synchronization. Activity is informational and never validates work.'),
                'fields' => [
                    'app_id' => ['label' => __('App ID'), 'secret' => false, 'rules' => ['nullable', 'integer', 'min:1']],
                    'client_id' => ['label' => __('Client ID'), 'secret' => false, 'rules' => ['nullable', 'string', 'max:100', 'regex:/^[A-Za-z0-9._-]+$/']],
                    'app_slug' => ['label' => __('App slug'), 'secret' => false, 'rules' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9-]+$/']],
                    'client_secret' => ['label' => __('Client secret'), 'secret' => true, 'rules' => ['nullable', 'string', 'max:255']],
                    'webhook_secret' => ['label' => __('Webhook secret'), 'secret' => true, 'rules' => ['nullable', 'string', 'min:16', 'max:255']],
                    'private_key' => ['label' => __('Private key (PEM)'), 'secret' => true, 'multiline' => true, 'rules' => ['nullable', 'string', 'max:10000']],
                ],
            ],
        ];
    }

    public function get(string $provider): IntegrationSetting
    {
        abort_unless(isset(self::definitions()[$provider]), 404);

        return IntegrationSetting::firstOrNew(['provider' => $provider], ['status' => HealthStatus::Unknown, 'config' => [], 'secrets' => []]);
    }

    public function enabled(string $provider): bool
    {
        return (bool) IntegrationSetting::where('provider', $provider)->value('enabled');
    }

    /**
     * Validates and stores configuration. Blank secrets keep their stored value.
     *
     * @param  array<string, mixed>  $input
     * @return array<string, mixed> masked changes
     */
    public function save(string $provider, array $input, bool $enabled, int $actorId): array
    {
        $definition = self::definitions()[$provider] ?? abort(404);
        $rules = collect($definition['fields'])->mapWithKeys(fn ($f, $key) => [$key => $f['rules']])->all();
        $data = validator($input, $rules, [], collect($definition['fields'])->map(fn ($f) => $f['label'])->all())->validate();

        if (filled($data['private_key'] ?? null) && ! @openssl_pkey_get_private($data['private_key'])) {
            throw ValidationException::withMessages(['private_key' => __('The private key is not a valid PEM key.')]);
        }

        $setting = $this->get($provider);
        $before = ($setting->config ?? []) + ['enabled' => $setting->enabled];
        $config = [];
        $secrets = $setting->secrets ?? [];

        foreach ($definition['fields'] as $key => $field) {
            $value = $data[$key] ?? null;
            if ($field['secret']) {
                if (filled($value)) {
                    $secrets[$key] = $value;
                }
            } else {
                $config[$key] = $value === '' ? null : $value;
            }
        }

        if ($enabled) {
            $missing = $this->missing($provider, $config, $secrets);
            if ($missing !== []) {
                throw ValidationException::withMessages(['enabled' => __('Complete the configuration before enabling: :fields.', ['fields' => implode(', ', $missing)])]);
            }
        }

        $changedSecrets = array_keys(array_diff_assoc($secrets, $setting->secrets ?? []));

        $setting->fill([
            'config' => $config,
            'secrets' => $secrets,
            'enabled' => $enabled,
            'status' => $enabled ? ($setting->status ?? HealthStatus::Unknown) : HealthStatus::Unknown,
            'updated_by' => $actorId,
        ])->save();

        return AuditLogger::diff($before, $config + ['enabled' => $enabled]) + ($changedSecrets ? ['secrets_changed' => $changedSecrets] : []);
    }

    /**
     * Runs the provider's connection check and records the result.
     *
     * @return array{status: HealthStatus, message: string}
     */
    public function check(string $provider): array
    {
        $setting = $this->get($provider);

        $result = match ($provider) {
            'github' => $this->checkGitHub($setting),
        };

        if ($setting->exists) {
            $setting->forceFill(['status' => $result['status'], 'status_message' => $result['message'], 'last_checked_at' => now()])->save();
        }

        SystemHealthCheck::create([
            'check' => "integration.{$provider}",
            'status' => $result['status'],
            'summary' => $result['message'],
            'checked_at' => now(),
        ]);

        return $result;
    }

    /**
     * @return list<string> labels of required fields that are empty
     */
    private function missing(string $provider, array $config, array $secrets): array
    {
        $required = match ($provider) {
            'github' => ['app_id', 'private_key', 'webhook_secret'],
        };
        $fields = self::definitions()[$provider]['fields'];

        return array_values(array_map(
            fn ($key) => $fields[$key]['label'],
            array_filter($required, fn ($key) => blank($config[$key] ?? $secrets[$key] ?? null)),
        ));
    }

    /**
     * Authenticates as the GitHub App (JWT) against the fixed GitHub API endpoint.
     *
     * @return array{status: HealthStatus, message: string}
     */
    private function checkGitHub(IntegrationSetting $setting): array
    {
        $appId = $setting->config['app_id'] ?? null;
        $key = $setting->secrets['private_key'] ?? null;

        if (! $appId || ! $key) {
            return ['status' => HealthStatus::Unknown, 'message' => __('Not configured.')];
        }

        try {
            $response = Http::timeout(10)
                ->withToken(self::githubJwt((string) $appId, $key))
                ->withHeaders(['Accept' => 'application/vnd.github+json', 'X-GitHub-Api-Version' => '2022-11-28'])
                ->get('https://api.github.com/app');
        } catch (Throwable) {
            return ['status' => HealthStatus::Failing, 'message' => __('GitHub could not be reached.')];
        }

        if ($response->successful()) {
            return ['status' => HealthStatus::Ok, 'message' => __('Authenticated as :name.', ['name' => mb_substr((string) $response->json('name'), 0, 100)])];
        }

        return ['status' => HealthStatus::Failing, 'message' => __('GitHub rejected the credentials (HTTP :status).', ['status' => $response->status()])];
    }

    public static function githubJwt(string $appId, string $privateKey): string
    {
        $encode = fn (string $data) => rtrim(strtr(base64_encode($data), '+/', '-_'), '=');
        $header = $encode(json_encode(['alg' => 'RS256', 'typ' => 'JWT']));
        $payload = $encode(json_encode(['iat' => time() - 60, 'exp' => time() + 540, 'iss' => $appId]));

        openssl_sign("{$header}.{$payload}", $signature, $privateKey, OPENSSL_ALGO_SHA256);

        return "{$header}.{$payload}.".$encode($signature);
    }
}
