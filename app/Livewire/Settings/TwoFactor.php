<?php

namespace App\Livewire\Settings;

use App\Enums\Role;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Services\System\AuditLogger;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Laravel\Fortify\Actions\ConfirmTwoFactorAuthentication;
use Laravel\Fortify\Actions\DisableTwoFactorAuthentication;
use Laravel\Fortify\Actions\EnableTwoFactorAuthentication;
use Laravel\Fortify\Actions\GenerateNewRecoveryCodes;
use Livewire\Component;

class TwoFactor extends Component
{
    use ConfirmsPassword;

    public string $code = '';

    public bool $showRecoveryCodes = false;

    public function enable(EnableTwoFactorAuthentication $enable): void
    {
        $this->resetErrorBag();
        if (! $this->passwordConfirmed()) {
            return;
        }

        $enable(Auth::user());
    }

    public function confirm(ConfirmTwoFactorAuthentication $confirm, AuditLogger $audit): void
    {
        $this->resetErrorBag();
        if (! $this->passwordConfirmed()) {
            return;
        }

        $confirm(Auth::user(), $this->code);
        $this->reset('code');
        $this->showRecoveryCodes = true;
        $audit->record('security.two_factor_enabled', Auth::user());
    }

    public function regenerate(GenerateNewRecoveryCodes $generate): void
    {
        $this->resetErrorBag();
        if (! $this->passwordConfirmed()) {
            return;
        }

        $generate(Auth::user());
        $this->showRecoveryCodes = true;
    }

    public function disable(DisableTwoFactorAuthentication $disable, AuditLogger $audit): void
    {
        $this->resetErrorBag();
        if (! $this->passwordConfirmed()) {
            return;
        }

        if (Auth::user()->hasRoleEnum(Role::SuperAdmin)) {
            throw ValidationException::withMessages(['code' => __('Two-factor authentication is mandatory for super administrators.')]);
        }

        $disable(Auth::user());
        $this->showRecoveryCodes = false;
        $audit->record('security.two_factor_disabled', Auth::user());
    }

    public function render(): View
    {
        $user = Auth::user()->fresh();

        return view('livewire.settings.two-factor', [
            'pending' => $user->two_factor_secret !== null && $user->two_factor_confirmed_at === null,
            'enabled' => $user->hasConfirmedTwoFactor(),
            'qrCode' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? $user->twoFactorQrCodeSvg() : null,
            'setupKey' => $user->two_factor_secret && ! $user->two_factor_confirmed_at ? decrypt($user->two_factor_secret) : null,
            'recoveryCodes' => $this->showRecoveryCodes && $user->two_factor_recovery_codes ? $user->recoveryCodes() : [],
            'mandatory' => $user->hasRoleEnum(Role::SuperAdmin),
        ])->title(__('Two-factor authentication'));
    }
}
