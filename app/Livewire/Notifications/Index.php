<?php

namespace App\Livewire\Notifications;

use App\Enums\NotificationType;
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

    public function updated(string $property): void
    {
        if (in_array($property, ['filter', 'kind'], true)) {
            $this->resetPage();
        }
    }

    public function markRead(string $id): void
    {
        Auth::user()->notifications()->whereKey($id)->update(['read_at' => now()]);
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
                ->when(NotificationType::tryFrom($this->kind), fn ($q, NotificationType $t) => $q->where('data->kind', $t->value))
                ->latest()
                ->paginate(20),
            'unreadCount' => $user->unreadNotifications()->count(),
            'kinds' => NotificationType::cases(),
        ])->title(__('Notifications'));
    }
}
