<?php

namespace App\Actions\System;

use App\Enums\HealthStatus;
use App\Models\SystemHealthCheck;
use App\Services\AI\AIProviderManager;
use App\Services\AI\AISettings;
use App\Services\System\AuditLogger;
use App\Services\System\HealthMonitor;

/**
 * "Test AI connection": reaches the server-controlled provider endpoint and
 * records the result (status, version, installed models) for System →
 * Artificial Intelligence. Not part of the general health check.
 */
class TestAiConnection
{
    public const CHECK = 'ai.provider';

    public function __construct(
        protected AIProviderManager $providers,
        protected AISettings $settings,
        protected AuditLogger $audit,
    ) {}

    public function handle(): SystemHealthCheck
    {
        $provider = $this->settings->provider();
        $result = $this->providers->provider($provider)->check();
        $default = $this->settings->defaultModel();

        $status = match (true) {
            ! $result['ok'] => HealthStatus::Failing,
            ! in_array($default, $result['models'], true) => HealthStatus::Warning,
            default => HealthStatus::Ok,
        };

        $summary = match ($status) {
            HealthStatus::Failing => __('Connection failed: :error', ['error' => HealthMonitor::sanitize((string) $result['error'])]),
            HealthStatus::Warning => __('Connected, but the default model :model is not installed.', ['model' => $default]),
            default => __('Connected. :count model(s) installed.', ['count' => count($result['models'])]),
        };

        $check = SystemHealthCheck::create([
            'check' => self::CHECK,
            'status' => $status,
            'summary' => $summary,
            'meta' => ['provider' => $provider, 'version' => $result['version'], 'models' => $result['models']],
            'checked_at' => now(),
        ]);

        $this->audit->record('ai.connection_tested', null, ['provider' => $provider, 'status' => $status->value]);

        return $check;
    }

    public static function latest(): ?SystemHealthCheck
    {
        return SystemHealthCheck::where('check', self::CHECK)->latest('checked_at')->latest('id')->first();
    }
}
