<?php

namespace App\Livewire\System;

use App\Actions\System\TestAiConnection;
use App\Actions\System\UpdateAiSettings;
use App\Enums\Feature;
use App\Enums\Permission;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Models\SystemSetting;
use App\Services\AI\AIPrompt;
use App\Services\AI\AIProviderManager;
use App\Services\AI\AISettings;
use App\Services\AI\AIUsageService;
use App\Services\System\AuditLogger;
use App\Services\System\Features;
use App\Services\System\SystemSettings;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * System → Artificial Intelligence: module state, runtime settings and
 * operational monitoring of FreeDev AI. Super administrators only.
 */
class Ai extends Component
{
    use ConfirmsPassword;

    public string $provider = 'ollama';

    /** @var list<string> */
    public array $models = [];

    public string $newModel = '';

    public string $default_model = '';

    public string $timeout = '';

    public string $context_length = '';

    public string $max_output = '';

    public string $daily_user_limit = '';

    public string $max_concurrent = '';

    public string $retention_days = '';

    public string $system_prompt = '';

    public string $period = '30';

    public function mount(AISettings $settings): void
    {
        $this->authorizeAccess();
        $this->fillForm($settings);
    }

    protected function fillForm(AISettings $settings): void
    {
        $this->provider = $settings->provider();
        $this->models = $settings->models();
        $this->default_model = $settings->defaultModel();
        $this->timeout = (string) $settings->timeout();
        $this->context_length = (string) $settings->contextLength();
        $this->max_output = (string) $settings->maxTokens();
        $this->daily_user_limit = (string) $settings->dailyUserLimit();
        $this->max_concurrent = (string) $settings->maxConcurrent();
        $this->retention_days = (string) $settings->retentionDays();
        $this->system_prompt = (string) $settings->customSystemPrompt();
        $this->newModel = '';
    }

    public function addModel(): void
    {
        $model = trim($this->newModel);
        $this->validate(['newModel' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/-]+$/']], [], ['newModel' => __('model')]);

        if (! in_array($model, $this->models, true)) {
            $this->models[] = $model;
        }

        $this->newModel = '';
    }

    public function save(UpdateAiSettings $action, AISettings $settings): void
    {
        $this->authorizeAccess();
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $action->handle(Auth::user(), [
            'ai.provider' => $this->provider,
            'ai.models' => $this->models,
            'ai.default_model' => $this->default_model,
            'ai.timeout' => $this->timeout,
            'ai.context_length' => $this->context_length,
            'ai.max_output' => $this->max_output,
            'ai.daily_user_limit' => $this->daily_user_limit,
            'ai.max_concurrent' => $this->max_concurrent,
            'ai.retention_days' => $this->retention_days,
            'ai.system_prompt' => $this->system_prompt,
        ]);

        $this->fillForm($settings);
        Flux::toast(__('Settings saved.'), variant: 'success');
    }

    public function revert(SystemSettings $settings, AISettings $ai, AuditLogger $audit): void
    {
        $this->authorizeAccess();
        if (! $this->passwordConfirmed()) {
            return;
        }

        $changes = $settings->revert('ai', Auth::user());
        $audit->record('settings.ai_reverted', null, ['changes' => array_map(fn ($c) => array_map(fn ($v) => is_string($v) ? mb_substr($v, 0, 120) : $v, $c), $changes)]);
        $this->fillForm($ai);
        Flux::toast(__('Previous settings restored.'), variant: 'success');
    }

    public function toggle(Features $features, AuditLogger $audit): void
    {
        $this->authorizeAccess();
        if (! $this->passwordConfirmed()) {
            return;
        }

        $enabled = ! $features->enabled(Feature::AiAssistant);
        $features->set(Feature::AiAssistant, $enabled, Auth::user());
        $audit->record('features.'.($enabled ? 'enabled' : 'disabled'), null, ['feature' => Feature::AiAssistant->value]);

        Flux::toast($enabled ? __('FreeDev AI enabled.') : __('FreeDev AI disabled. Conversations are kept.'), variant: 'success');
    }

    public function testConnection(TestAiConnection $action): void
    {
        $this->authorizeAccess();
        if (! $this->passwordConfirmed()) {
            return;
        }

        $check = $action->handle();
        Flux::toast($check->summary, variant: $check->status->value === 'ok' ? 'success' : ($check->status->value === 'warning' ? 'warning' : 'danger'));
    }

    public function render(AISettings $settings, AIUsageService $usage, SystemSettings $store): View
    {
        $since = match ($this->period) {
            '1' => now()->subDay(),
            '7' => now()->subDays(7),
            '30' => now()->subDays(30),
            default => null,
        };
        $check = TestAiConnection::latest();
        $installed = (array) ($check?->meta['models'] ?? []);
        $queueConnection = (string) config('ai.queue.connection');

        return view('livewire.system.ai', [
            'enabled' => $settings->enabled(),
            'providers' => AIProviderManager::labels(),
            'endpoint' => (string) config('ai.providers.'.$settings->provider().'.base_url'),
            'check' => $check,
            'installed' => $installed,
            'modelOptions' => array_values(array_unique([...$installed, ...$settings->models(), ...$this->models])),
            'stats' => $usage->stats($since),
            'pending' => $usage->pending(),
            'canRevert' => $store->canRevert('ai'),
            'defaultPrompt' => AIPrompt::DEFAULT,
            'maxTimeout' => (int) config('ai.max_timeout'),
            'queueDriver' => config("queue.connections.{$queueConnection}.driver"),
            'queueConnection' => $queueConnection,
        ])->title(__('Artificial Intelligence'));
    }

    private function authorizeAccess(): void
    {
        $this->authorize('manage', SystemSetting::class);
        abort_unless(Auth::user()->can(Permission::ManageAi->value), 403);
    }
}
