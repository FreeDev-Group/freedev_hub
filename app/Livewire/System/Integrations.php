<?php

namespace App\Livewire\System;

use App\Livewire\Concerns\ConfirmsPassword;
use App\Models\GitHubSyncRun;
use App\Models\IntegrationSetting;
use App\Models\Repository;
use App\Models\SystemHealthCheck;
use App\Models\SystemSetting;
use App\Services\System\AuditLogger;
use App\Services\System\Integrations as IntegrationRegistry;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Integrations extends Component
{
    use ConfirmsPassword;

    public string $editing = '';

    public bool $enabled = false;

    /** @var array<string, string> non-secret values; secret inputs start empty */
    public array $fields = [];

    public function mount(): void
    {
        $this->authorize('manage', SystemSetting::class);
    }

    public function edit(string $provider, IntegrationRegistry $registry): void
    {
        $this->authorize('manage', SystemSetting::class);
        $setting = $registry->get($provider);

        $this->editing = $provider;
        $this->enabled = (bool) $setting->enabled;
        $this->fields = collect(IntegrationRegistry::definitions()[$provider]['fields'])
            ->mapWithKeys(fn ($f, $key) => [$key => $f['secret'] ? '' : (string) ($setting->config[$key] ?? '')])
            ->all();
        $this->resetValidation();
        Flux::modal('integration-form')->show();
    }

    public function save(IntegrationRegistry $registry, AuditLogger $audit): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $changes = $registry->save($this->editing, array_map(fn ($v) => $v === '' ? null : $v, $this->fields), $this->enabled, Auth::id());
        $audit->record('integrations.updated', $registry->get($this->editing), ['provider' => $this->editing, 'changes' => $changes]);

        Flux::modal('integration-form')->close();
        Flux::toast(__('Integration saved.'), variant: 'success');
        $this->reset('editing', 'fields', 'enabled');
    }

    public function check(string $provider, IntegrationRegistry $registry, AuditLogger $audit): void
    {
        $this->authorize('manage', SystemSetting::class);
        $result = $registry->check($provider);
        $audit->record('integrations.checked', null, ['provider' => $provider, 'status' => $result['status']->value]);

        Flux::toast($result['message'], variant: $result['status']->value === 'ok' ? 'success' : 'danger');
    }

    public function syncGitHub(AuditLogger $audit): void
    {
        $this->authorize('manage', SystemSetting::class);
        Artisan::call('github:sync');
        $audit->record('integrations.github_sync_requested');

        Flux::toast(trim(Artisan::output()), variant: 'success');
    }

    public function render(): View
    {
        $definitions = IntegrationRegistry::definitions();

        return view('livewire.system.integrations', [
            'definitions' => $definitions,
            'settings' => IntegrationSetting::whereIn('provider', array_keys($definitions))->get()->keyBy('provider'),
            'history' => SystemHealthCheck::where('check', 'like', 'integration.%')->latest('checked_at')->limit(10)->get(),
            'syncRuns' => GitHubSyncRun::latest('started_at')->latest('id')->limit(15)->get(),
            'repositoryCount' => Repository::where('provider', 'github')->count(),
            'webhookUrl' => route('github.webhook'),
            'callbackUrl' => route('github.callback'),
        ])->title(__('Integrations'));
    }
}
