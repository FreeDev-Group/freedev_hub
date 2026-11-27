<?php

namespace App\Livewire\Concerns;

use Livewire\Attributes\Locked;

/**
 * Re-authentication for sensitive Livewire actions.
 *
 * Route middleware only runs on the first page load; Livewire actions call
 * passwordConfirmed() before changing sensitive state.
 */
trait ConfirmsPassword
{
    #[Locked]
    public string $returnUrl = '';

    public function mountConfirmsPassword(): void
    {
        $this->returnUrl = url()->current();
    }

    protected function passwordConfirmed(): bool
    {
        $confirmedAt = (int) session('auth.password_confirmed_at', 0);

        if (time() - $confirmedAt < (int) config('system.reauth_timeout')) {
            return true;
        }

        session()->put('url.intended', $this->returnUrl ?: route('dashboard'));
        $this->redirectRoute('password.confirm');

        return false;
    }
}
