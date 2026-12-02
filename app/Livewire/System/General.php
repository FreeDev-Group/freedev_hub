<?php

namespace App\Livewire\System;

use App\Actions\System\UpdateGeneralSettings;
use App\Enums\Locale;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Models\SystemSetting;
use App\Services\System\AuditLogger;
use App\Services\System\SystemSettings;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithFileUploads;

class General extends Component
{
    use ConfirmsPassword, WithFileUploads;

    public string $app_name = '';

    public string $default_locale = '';

    public string $timezone = '';

    public bool $invitations_enabled = true;

    public string $password_link_expiry = '';

    public string $invitation_expiry_hours = '24';

    public bool $maintenance_enabled = false;

    public string $maintenance_message = '';

    public $logo = null;

    public bool $remove_logo = false;

    public function mount(SystemSettings $settings): void
    {
        $this->authorize('manage', SystemSetting::class);
        $this->fillForm($settings);
    }

    protected function fillForm(SystemSettings $settings): void
    {
        $v = $settings->values('general');
        $this->app_name = (string) $v['general.app_name'];
        $this->default_locale = (string) $v['general.default_locale'];
        $this->timezone = (string) $v['general.timezone'];
        $this->invitations_enabled = (bool) $v['general.invitations_enabled'];
        $this->password_link_expiry = (string) $v['general.password_link_expiry'];
        $this->invitation_expiry_hours = (string) $v['general.invitation_expiry_hours'];
        $this->maintenance_enabled = (bool) $v['general.maintenance_enabled'];
        $this->maintenance_message = (string) $v['general.maintenance_message'];
        $this->reset('logo', 'remove_logo');
    }

    public function save(UpdateGeneralSettings $action, SystemSettings $settings): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $action->handle(Auth::user(), [
            'general.app_name' => $this->app_name ?: null,
            'general.default_locale' => $this->default_locale ?: null,
            'general.timezone' => $this->timezone ?: null,
            'general.invitations_enabled' => $this->invitations_enabled,
            'general.password_link_expiry' => $this->password_link_expiry === '' ? null : $this->password_link_expiry,
            'general.invitation_expiry_hours' => $this->invitation_expiry_hours === '' ? null : $this->invitation_expiry_hours,
            'general.maintenance_enabled' => $this->maintenance_enabled,
            'general.maintenance_message' => $this->maintenance_message ?: null,
        ], $this->logo, $this->remove_logo);

        $this->fillForm($settings);
        Flux::toast(__('Settings saved.'), variant: 'success');
    }

    public function revert(SystemSettings $settings, AuditLogger $audit): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }

        $changes = $settings->revert('general', Auth::user());
        $audit->record('settings.general_reverted', null, ['changes' => $changes]);
        $this->fillForm($settings);
        Flux::toast(__('Previous settings restored.'), variant: 'success');
    }

    public function render(SystemSettings $settings): View
    {
        return view('livewire.system.general', [
            'locales' => Locale::cases(),
            'timezones' => \DateTimeZone::listIdentifiers(),
            'hasLogo' => (bool) $settings->get('general.logo_path'),
            'canRevert' => $settings->canRevert('general'),
            'envName' => config('app.name'),
        ])->title(__('General settings'));
    }
}
