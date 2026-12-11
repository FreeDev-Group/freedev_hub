<?php

namespace App\Livewire\Notifications;

use App\Notifications\WorkflowNotification;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\On;
use Livewire\Component;

/**
 * Top bar notification center: unread counter and latest notifications.
 */
class Bell extends Component
{
    /** Re-render after notifications are read on the notifications page. */
    #[On('notifications-read')]
    public function refresh(): void {}

    public function markAllRead(): void
    {
        Auth::user()->unreadNotifications()->update(['read_at' => now()]);
    }

    public function render(): View
    {
        $user = Auth::user();

        return view('livewire.notifications.bell', [
            'unread' => $user->unreadNotifications()->count(),
            'actionRequired' => WorkflowNotification::whereActionRequired($user->unreadNotifications())->count(),
            'latest' => $user->notifications()->latest()->limit(8)->get(),
        ]);
    }
}
