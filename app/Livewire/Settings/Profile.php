<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateProfile;
use App\Enums\Locale;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Profile extends Component
{
    public string $name = '';

    public string $email = '';

    public string $locale = '';

    public string $timezone = '';

    public function mount(): void
    {
        $user = Auth::user();

        $this->name = $user->name;
        $this->email = $user->email;
        $this->locale = $user->locale;
        $this->timezone = (string) $user->timezone;
    }

    public function save(UpdateProfile $updateProfile): void
    {
        $this->resetErrorBag();

        $user = Auth::user();
        $localeChanged = $user->locale !== $this->locale;

        $updateProfile->handle($user, [
            'name' => $this->name,
            'email' => $this->email,
            'locale' => $this->locale,
            'timezone' => $this->timezone,
        ]);

        if ($localeChanged) {
            // Reload so the whole interface picks up the new language.
            $this->redirectRoute('settings.profile', navigate: false);

            return;
        }

        $this->dispatch('profile-updated');
    }

    public function render(): View
    {
        return view('livewire.settings.profile', [
            'locales' => Locale::cases(),
            'timezones' => \DateTimeZone::listIdentifiers(),
        ])->title(__('Profile'));
    }
}
