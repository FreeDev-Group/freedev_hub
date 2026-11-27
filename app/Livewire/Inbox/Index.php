<?php

namespace App\Livewire\Inbox;

use App\Services\OperationalInbox;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

/**
 * Operational inbox: work waiting on the user, computed from live data.
 */
class Index extends Component
{
    public function render(OperationalInbox $inbox): View
    {
        $user = Auth::user();
        OperationalInbox::forget($user);

        return view('livewire.inbox.index', [
            'sections' => $inbox->sections($user),
        ])->title(__('Inbox'));
    }
}
