<?php

namespace App\Livewire\Settings;

use App\Enums\Role;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Models\User;
use App\Services\System\AuditLogger;
use Illuminate\Contracts\Encryption\DecryptException;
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

        $user = Auth::user();

        if ($user->hasConfirmedTwoFactor()) {
            return;
        }

        // A pending secret encrypted under a previous APP_KEY can never be shown or confirmed: replace it.
        $enable($user, force: $this->pendingSecret($user) === false);
    }

    public function confirm(ConfirmTwoFactorAuthentication $confirm, AuditLogger $audit): void
    {
        $this->resetErrorBag();
        if (! $this->passwordConfirmed()) {
            return;
        }

        $this->code = preg_replace('/\s+/', '', $this->code);
        $this->validate(
            ['code' => ['required', 'digits:6']],
            ['code.digits' => __('Enter the 6-digit code shown in your authenticator app.')],
            ['code' => __('authentication code')],
        );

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

    /**
     * The decrypted secret of an unconfirmed enrollment: null when none is pending, false when unreadable.
     */
    private function pendingSecret(User $user): string|false|null
    {
        if ($user->two_factor_secret === null || $user->two_factor_confirmed_at !== null) {
            return null;
        }

        try {
            return decrypt($user->two_factor_secret);
        } catch (DecryptException) {
            return false;
        }
    }

    public function render(): View
    {
        $user = Auth::user()->fresh();
        $secret = $this->pendingSecret($user);

        return view('livewire.settings.two-factor', [
            'pending' => is_string($secret),
            'unreadable' => $secret === false,
            'enabled' => $user->hasConfirmedTwoFactor(),
            'qrCode' => is_string($secret) ? $user->twoFactorQrCodeSvg() : null,
            'setupKey' => is_string($secret) ? $secret : null,
            'recoveryCodes' => $this->showRecoveryCodes && $user->two_factor_recovery_codes ? $user->recoveryCodes() : [],
            'mandatory' => $user->hasRoleEnum(Role::SuperAdmin),
        ])->title(__('Two-factor authentication'));
    }
}
