<?php

namespace App\Livewire\System;

use App\Models\AuditLog as AuditEntry;
use App\Models\SystemSetting;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class AuditLog extends Component
{
    use WithPagination;

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $area = '';

    #[Url(except: '')]
    public string $from = '';

    #[Url(except: '')]
    public string $to = '';

    public function mount(): void
    {
        $this->authorize('manage', SystemSetting::class);
    }

    public function updated(): void
    {
        $this->resetPage();
    }

    public function render(): View
    {
        $entries = AuditEntry::query()
            ->with('user:id,name,email')
            ->when($this->area !== '', fn ($q) => $q->where('action', 'like', $this->area.'.%'))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->where('action', 'like', "%{$this->search}%")
                ->orWhereHas('user', fn ($u) => $u->where('name', 'like', "%{$this->search}%")->orWhere('email', 'like', "%{$this->search}%"))))
            ->when(strtotime($this->from), fn ($q) => $q->where('created_at', '>=', Carbon::parse($this->from)->startOfDay()))
            ->when(strtotime($this->to), fn ($q) => $q->where('created_at', '<=', Carbon::parse($this->to)->endOfDay()))
            ->latest('created_at')
            ->latest('id')
            ->paginate(25);

        return view('livewire.system.audit-log', [
            'entries' => $entries,
            'areas' => ['auth', 'settings', 'mail', 'integrations', 'features', 'resources', 'security', 'users'],
        ])->title(__('Audit log'));
    }
}
