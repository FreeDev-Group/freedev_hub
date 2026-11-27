<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateNotificationPreferences;
use App\Enums\NotificationType;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Notifications extends Component
{
    /** @var array<string, array{database: bool, mail: bool}> */
    public array $preferences = [];

    public function mount(): void
    {
        $user = Auth::user();

        foreach (NotificationType::cases() as $type) {
            $this->preferences[$type->value] = [
                'database' => $user->wantsNotification($type, 'database'),
                'mail' => $user->wantsNotification($type, 'mail'),
            ];
        }
    }

    public function save(UpdateNotificationPreferences $action): void
    {
        $action->handle(Auth::user(), $this->preferences);
        $this->dispatch('preferences-updated');
    }

    public function render(): View
    {
        return view('livewire.settings.notifications', [
            'types' => NotificationType::forRole(Auth::user()->primaryRole()),
        ])->title(__('Notifications'));
    }
}
