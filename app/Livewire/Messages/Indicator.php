<?php

namespace App\Livewire\Messages;

use App\Services\Communication\CommunicationAccess;
use App\Services\Communication\ConversationInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/** Top bar shortcut to Messages with the number of unread conversations (polled). */
class Indicator extends Component
{
    public function render(ConversationInbox $inbox, CommunicationAccess $access): View
    {
        $user = Auth::user();

        return view('livewire.messages.indicator', [
            'available' => $access->canMessage($user),
            'unread' => $inbox->unreadConversations($user),
        ]);
    }
}
