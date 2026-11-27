<?php

namespace App\Livewire\System;

use App\Actions\System\ManageSuperAdmins;
use App\Actions\System\RevokeSession;
use App\Enums\Role;
use App\Livewire\Concerns\ConfirmsPassword;
use App\Models\SystemSetting;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Livewire\Component;
use Livewire\WithPagination;

class Security extends Component
{
    use ConfirmsPassword, WithPagination;

    public string $name = '';

    public string $email = '';

    public function mount(): void
    {
        $this->authorize('manage', SystemSetting::class);
    }

    public function invite(ManageSuperAdmins $action): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $user = $action->invite(Auth::user(), $this->name, $this->email);
        Flux::modal('invite-super-admin')->close();
        Flux::toast(__(':name invited. A set-password link was emailed.', ['name' => $user->name]), variant: 'success');
        $this->reset('name', 'email');
    }

    public function setActive(int $userId, bool $active, ManageSuperAdmins $action): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $action->setActive(Auth::user(), User::findOrFail($userId), $active);
        Flux::toast($active ? __('Account reactivated.') : __('Account deactivated and signed out.'), variant: 'success');
    }

    public function revoke(string $reference, RevokeSession $action): void
    {
        $this->authorize('manage', SystemSetting::class);
        if (! $this->passwordConfirmed()) {
            return;
        }
        $this->resetErrorBag();

        $action->handle(Auth::user(), $reference, session()->getId());
        Flux::toast(__('Session ended.'), variant: 'success');
    }

    public function render(): View
    {
        $databaseSessions = config('session.driver') === 'database';

        return view('livewire.system.security', [
            'superAdmins' => User::role(Role::SuperAdmin->value)->orderBy('name')->get(),
            'sessions' => $databaseSessions
                ? DB::table('sessions')->leftJoin('users', 'users.id', '=', 'sessions.user_id')
                    ->whereNotNull('sessions.user_id')
                    ->select('sessions.id', 'sessions.ip_address', 'sessions.user_agent', 'sessions.last_activity', 'users.name', 'users.email')
                    ->orderByDesc('sessions.last_activity')
                    ->paginate(15)
                    ->through(fn ($s) => (object) [...(array) $s, 'id' => RevokeSession::reference($s->id)])
                : null,
            'currentSession' => RevokeSession::reference(session()->getId()),
            'roles' => Role::cases(),
        ])->title(__('Security'));
    }
}
