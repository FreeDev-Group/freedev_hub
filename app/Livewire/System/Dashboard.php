<?php

namespace App\Livewire\System;

use App\Enums\Feature;
use App\Enums\ResourceStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\EmailDelivery;
use App\Models\IntegrationSetting;
use App\Models\Resource;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\Features;
use App\Services\System\HealthMonitor;
use App\Services\System\SystemSettings;
use Illuminate\Contracts\View\View;
use Livewire\Component;

/**
 * Technical dashboard of the System Administration workspace.
 */
class Dashboard extends Component
{
    public function mount(): void
    {
        $this->authorize('manage', SystemSetting::class);
    }

    public function render(HealthMonitor $monitor, SystemSettings $settings, Features $features): View
    {
        return view('livewire.system.dashboard', [
            'checks' => $monitor->latest(),
            'names' => Health::names(),
            'maintenance' => $settings->get('general.maintenance_enabled'),
            'mailer' => $settings->get('mail.enabled') ? 'smtp · '.$settings->get('mail.host') : config('mail.default').' ('.__('server default').')',
            'failedEmails' => EmailDelivery::where('status', 'failed')->where('created_at', '>=', now()->subDay())->count(),
            'integrations' => IntegrationSetting::where('enabled', true)->count(),
            'disabledFeatures' => collect(Feature::cases())->reject(fn ($f) => $features->enabled($f))->map->label(),
            'superAdmins' => User::role(Role::SuperAdmin->value)->where('is_active', true)->count(),
            'missingTwoFactor' => User::role(Role::SuperAdmin->value)->where('is_active', true)->whereNull('two_factor_confirmed_at')->count(),
            'publishedResources' => Resource::where('status', ResourceStatus::Published)->count(),
            'recentAudit' => AuditLog::with('user:id,name')->latest('created_at')->latest('id')->limit(8)->get(),
        ])->title(__('System Administration'));
    }
}
