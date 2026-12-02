<?php

namespace App\Livewire\Admin\Users;

use App\Actions\Users\ResendInvitation;
use App\Actions\Users\SetUserActiveStatus;
use App\Enums\AccountStatus;
use App\Enums\Role;
use App\Livewire\Concerns\WithSorting;
use App\Models\Cohort;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithSorting;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $role = '';

    #[Url(except: '')]
    public string $status = '';

    #[Url(except: '')]
    public string $cohort = '';

    public ?int $confirmingUserId = null;

    public function mount(): void
    {
        $this->authorize('viewAny', User::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['search', 'role', 'status', 'cohort'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('search', 'role', 'status', 'cohort', 'sortBy', 'sortDirection');
        $this->resetPage();
    }

    protected function sortableColumns(): array
    {
        return ['name' => 'name', 'email' => 'email', 'created' => 'created_at', 'status' => 'is_active'];
    }

    public function confirmDeactivation(int $userId): void
    {
        $this->confirmingUserId = $userId;
        Flux::modal('confirm-deactivation')->show();
    }

    public function deactivate(SetUserActiveStatus $action): void
    {
        $this->resetErrorBag();

        $user = User::findOrFail($this->confirmingUserId);
        $this->authorize('deactivate', $user);

        $action->handle(Auth::user(), $user, false);

        Flux::modal('confirm-deactivation')->close();
        Flux::toast(__(':name has been deactivated.', ['name' => $user->name]), variant: 'success');
        $this->confirmingUserId = null;
    }

    public function reactivate(int $userId, SetUserActiveStatus $action): void
    {
        $user = User::findOrFail($userId);
        $this->authorize('update', $user);

        $action->handle(Auth::user(), $user, true);

        Flux::toast(__(':name has been reactivated.', ['name' => $user->name]), variant: 'success');
    }

    public function resendInvitation(int $userId, ResendInvitation $action): void
    {
        $this->resetErrorBag();

        $user = User::findOrFail($userId);
        $this->authorize('invite', $user);

        $action->handle(Auth::user(), $user);

        Flux::toast(__('Invitation queued for :email. Its status updates here once the mail server accepts it.', ['email' => $user->email]), variant: 'success');
    }

    public function render(): View
    {
        $users = User::query()
            ->with(['roles', 'cohort'])
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('name', 'like', "%{$this->search}%")
                ->orWhere('email', 'like', "%{$this->search}%")))
            ->when(Role::tryFrom($this->role), fn ($q, Role $role) => $q->role($role->value))
            ->when(AccountStatus::tryFrom($this->status), fn ($q, AccountStatus $status) => $q->withAccountStatus($status))
            ->when($this->cohort !== '', fn ($q) => $q->where('cohort_id', $this->cohort))
            ->tap(fn ($q) => $this->applySorting($q, 'name'))
            ->paginate(15);

        return view('livewire.admin.users.index', [
            'users' => $users,
            'roles' => Role::cases(),
            'statuses' => AccountStatus::cases(),
            'cohorts' => Cohort::orderBy('name')->get(['id', 'name']),
            'confirming' => $this->confirmingUserId ? User::find($this->confirmingUserId) : null,
            'filtered' => $this->search !== '' || $this->role !== '' || $this->status !== '' || $this->cohort !== '',
        ])->title(__('Users'));
    }
}
