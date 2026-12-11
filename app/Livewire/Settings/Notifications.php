<?php

namespace App\Livewire\Settings;

use App\Actions\Settings\UpdateNotificationPreferences;
use App\Enums\NotificationCategory;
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
        // Only the types offered to the user's role can be changed from this page.
        $offered = array_map(fn (NotificationType $t) => $t->value, NotificationType::forRole(Auth::user()->primaryRole()));
        $action->handle(Auth::user(), array_intersect_key($this->preferences, array_flip($offered)));
        $this->dispatch('preferences-updated');
    }

    public function render(): View
    {
        $types = NotificationType::forRole(Auth::user()->primaryRole());

        return view('livewire.settings.notifications', [
            'types' => $types,
            // Grouped in category order: account, projects, training, reviews, deadlines.
            'groups' => collect(NotificationCategory::cases())
                ->map(fn (NotificationCategory $c) => ['category' => $c, 'types' => array_values(array_filter($types, fn (NotificationType $t) => $t->category() === $c))])
                ->filter(fn (array $g) => $g['types'] !== [])
                ->values(),
        ])->title(__('Notifications'));
    }
}
