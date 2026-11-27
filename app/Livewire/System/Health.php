<?php

namespace App\Livewire\System;

use App\Models\SystemSetting;
use App\Services\System\HealthMonitor;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Livewire\Component;

class Health extends Component
{
    public function mount(): void
    {
        $this->authorize('manage', SystemSetting::class);
    }

    public function run(HealthMonitor $monitor): void
    {
        $this->authorize('manage', SystemSetting::class);
        $monitor->run();
        Flux::toast(__('Health checks completed.'), variant: 'success');
    }

    public function render(HealthMonitor $monitor): View
    {
        return view('livewire.system.health', [
            'checks' => $monitor->latest(),
            'names' => self::names(),
        ])->title(__('System health'));
    }

    /**
     * @return array<string, string>
     */
    public static function names(): array
    {
        return [
            'database' => __('Database'), 'queue' => __('Queue and failed jobs'), 'scheduler' => __('Scheduler heartbeat'),
            'storage' => __('Storage'), 'integrations' => __('Integrations'), 'errors' => __('Application errors'),
            'backup' => __('Backups'), 'version' => __('Application version'),
        ];
    }
}
