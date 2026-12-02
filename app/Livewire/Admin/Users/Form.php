<?php

namespace App\Livewire\Admin\Users;

use App\Actions\Users\CreateUser;
use App\Actions\Users\UpdateUser;
use App\Enums\Locale;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\User;
use App\Services\System\SystemSettings;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;

class Form extends Component
{
    public ?User $user = null;

    public string $name = '';

    public string $email = '';

    public string $role = 'mentee';

    public string $cohort_id = '';

    public string $locale = 'en';

    public function mount(?User $user = null): void
    {
        if ($user?->exists) {
            $this->authorize('update', $user);
            $this->user = $user;
            $this->name = $user->name;
            $this->email = $user->email;
            $this->role = $user->primaryRole()?->value ?? Role::Mentee->value;
            $this->cohort_id = (string) $user->cohort_id;
            $this->locale = $user->locale;
        } else {
            $this->authorize('create', User::class);
            $this->user = null;
        }
    }

    public function save(CreateUser $create, UpdateUser $update): void
    {
        $this->resetErrorBag();

        $input = [
            'name' => $this->name,
            'email' => $this->email,
            'role' => $this->role,
            'cohort_id' => $this->cohort_id === '' ? null : (int) $this->cohort_id,
            'locale' => $this->locale,
        ];

        if ($this->user) {
            $this->authorize('update', $this->user);
            $update->handle(Auth::user(), $this->user, $input);
            session()->flash('toast', ['text' => __('User updated.')]);
        } else {
            $this->authorize('create', User::class);
            $user = $create->handle($input, Auth::user());
            session()->flash('toast', ['text' => app(SystemSettings::class)->get('general.invitations_enabled')
                ? __('Account created. An invitation is being emailed to :email; the account stays pending until they choose a password.', ['email' => $user->email])
                : __('Account created. Send the invitation from the Users list when ready.')]);
        }

        $this->redirectRoute('admin.users.index', navigate: true);
    }

    public function render(): View
    {
        $title = $this->user ? __('Edit user') : __('New user');

        return view('livewire.admin.users.form', [
            'title' => $title,
            'roles' => Role::assignable(),
            'locales' => Locale::cases(),
            'cohorts' => Cohort::orderBy('name')->get(['id', 'name']),
            'invitationHours' => (int) app(SystemSettings::class)->get('general.invitation_expiry_hours'),
        ])->title($title);
    }
}
