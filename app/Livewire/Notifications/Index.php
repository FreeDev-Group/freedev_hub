<?php

namespace App\Livewire\Notifications;

use App\Enums\NotificationCategory;
use App\Enums\NotificationType;
use App\Notifications\WorkflowNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: 'all')]
    public string $filter = 'all';

    #[Url(except: '')]
    public string $kind = '';

    #[Url(except: '')]
    public string $category = '';

    public function updated(string $property): void
    {
        if (in_array($property, ['filter', 'kind', 'category'], true)) {
            $this->resetPage();
        }
    }

    public function markRead(string $id): void
    {
        Auth::user()->notifications()->whereKey($id)->update(['read_at' => now()]);
        $this->dispatch('notifications-read');
    }

    public function clearFilters(): void
    {
        $this->reset('filter', 'kind', 'category');
        $this->resetPage();
    }

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
        $this->dispatch('notifications-read');
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.notifications.index', [
            'notifications' => $user->notifications()
                ->when($this->filter === 'unread', fn ($q) => $q->whereNull('read_at'))
                ->when($this->filter === 'action', fn ($q) => WorkflowNotification::whereActionRequired($q->whereNull('read_at')))
                ->when(NotificationType::tryFrom($this->kind), fn ($q, NotificationType $t) => $q->where('data->kind', $t->value))
                // Category is derived from the type, so older notifications (stored before categories) match too.
                ->when(NotificationCategory::tryFrom($this->category), fn ($q, NotificationCategory $c) => $q->whereIn('data->kind', array_map(fn (NotificationType $t) => $t->value, $c->types())))
                ->latest()
                ->paginate(20),
            'unreadCount' => $user->unreadNotifications()->count(),
            'actionCount' => WorkflowNotification::whereActionRequired($user->unreadNotifications())->count(),
            'kinds' => NotificationType::cases(),
            'categories' => NotificationCategory::cases(),
            'filtered' => $this->filter !== 'all' || $this->kind !== '' || $this->category !== '',
        ])->title(__('Notifications'));
    }
}
