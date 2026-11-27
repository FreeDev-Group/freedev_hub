<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdatePassword;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class Password extends Component
{
    public string $current_password = '';

    public string $password = '';

    public string $password_confirmation = '';

    public function save(UpdatePassword $updatePassword): void
    {
        $this->resetErrorBag();

        try {
            $updatePassword->handle(Auth::user(), [
                'current_password' => $this->current_password,
                'password' => $this->password,
                'password_confirmation' => $this->password_confirmation,
            ]);
        } catch (ValidationException $e) {
            $this->reset('current_password', 'password', 'password_confirmation');

            throw $e;
        }

        $this->reset('current_password', 'password', 'password_confirmation');
        $this->dispatch('password-updated');
    }

    public function render(): View
    {
        return view('livewire.settings.password')->title(__('Password'));
    }
}
