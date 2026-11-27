<?php

namespace App\Livewire\Reports;

use App\Actions\Mentorship\SubmitWeeklyReport;
use App\Models\WeeklyReport;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    public string $accomplishments = '';

    public string $next_steps = '';

    public string $blockers = '';

    public function mount(): void
    {
        $this->authorize('create', WeeklyReport::class);

        if ($current = $this->currentReport()) {
            $this->accomplishments = $current->accomplishments;
            $this->next_steps = (string) $current->next_steps;
            $this->blockers = (string) $current->blockers;
        }
    }

    public function save(SubmitWeeklyReport $action): void
    {
        $this->resetErrorBag();

        $this->authorize('create', WeeklyReport::class);

        $isUpdate = $this->currentReport() !== null;

        $action->handle(Auth::user(), [
            'accomplishments' => $this->accomplishments,
            'next_steps' => $this->next_steps,
            'blockers' => $this->blockers,
        ]);

        Flux::toast($isUpdate ? __('Weekly report updated.') : __('Weekly report submitted.'), variant: 'success');
    }

    protected function currentReport(): ?WeeklyReport
    {
        return Auth::user()->weeklyReports()
            ->whereDate('week_start', SubmitWeeklyReport::currentWeek())
            ->first();
    }

    public function render(): View
    {
        $current = $this->currentReport();

        return view('livewire.reports.index', [
            'current' => $current,
            'week' => SubmitWeeklyReport::currentWeek(),
            'hasMentor' => Auth::user()->activeMentorship()->exists(),
            'past' => Auth::user()->weeklyReports()
                ->with('reviewer')
                ->when($current, fn ($q) => $q->whereKeyNot($current->id))
                ->latest('week_start')
                ->paginate(10),
        ])->title(__('Weekly reports'));
    }
}
