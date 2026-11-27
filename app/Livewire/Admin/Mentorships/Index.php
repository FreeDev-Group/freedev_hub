<?php

namespace App\Livewire\Admin\Mentorships;

use App\Actions\Mentorship\AssignMentor;
use App\Actions\Mentorship\EndMentorship;
use App\Enums\Role;
use App\Livewire\Concerns\WithSorting;
use App\Models\Cohort;
use App\Models\Mentorship;
use App\Models\User;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination, WithSorting;

    #[Url(except: 'active')]
    public string $tab = 'active';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $cohort = '';

    public string $mentee_id = '';

    public string $mentor_id = '';

    public ?int $endingId = null;

    public string $reason = '';

    public function mount(): void
    {
        $this->authorize('viewAny', Mentorship::class);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'search', 'cohort'], true)) {
            $this->resetPage();
        }
    }

    public function openAssign(?int $menteeId = null): void
    {
        $this->authorize('create', Mentorship::class);
        $this->resetValidation();
        $this->mentee_id = (string) $menteeId;
        $this->mentor_id = '';
        Flux::modal('assign-mentor')->show();
    }

    public function assign(AssignMentor $action): void
    {
        $this->resetErrorBag();

        $this->authorize('create', Mentorship::class);

        $this->validate([
            'mentee_id' => ['required', 'integer'],
            'mentor_id' => ['required', 'integer'],
        ], attributes: ['mentee_id' => __('mentee'), 'mentor_id' => __('mentor')]);

        $mentee = User::find($this->mentee_id) ?? throw ValidationException::withMessages(['mentee_id' => __('Select an active mentee.')]);
        $mentor = User::find($this->mentor_id) ?? throw ValidationException::withMessages(['mentor_id' => __('Select an active mentor.')]);

        $action->handle(Auth::user(), $mentee, $mentor);

        Flux::modal('assign-mentor')->close();
        Flux::toast(__(':mentor now mentors :mentee.', ['mentor' => $mentor->name, 'mentee' => $mentee->name]), variant: 'success');
        $this->reset('mentee_id', 'mentor_id');
    }

    public function confirmEnd(int $id): void
    {
        $this->resetValidation();
        $this->endingId = $id;
        $this->reason = '';
        Flux::modal('end-mentorship')->show();
    }

    public function end(EndMentorship $action): void
    {
        $this->resetErrorBag();

        $mentorship = Mentorship::findOrFail($this->endingId);
        $this->authorize('end', $mentorship);

        $action->handle(Auth::user(), $mentorship, $this->reason);

        Flux::modal('end-mentorship')->close();
        Flux::toast(__('Mentorship ended.'), variant: 'success');
        $this->reset('endingId', 'reason');
    }

    protected function sortableColumns(): array
    {
        return ['since' => 'started_at', 'ended' => 'ended_at'];
    }

    public function render(): View
    {
        $mentorships = Mentorship::query()
            ->with(['mentor', 'mentee.cohort', 'ender'])
            ->when($this->tab === 'history', fn ($q) => $q->whereNotNull('ended_at')->latest('ended_at'))
            ->when($this->tab !== 'history', fn ($q) => $q->active()->latest('started_at'))
            ->when($this->search !== '', fn ($q) => $q->where(fn ($q) => $q
                ->whereHas('mentee', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))
                ->orWhereHas('mentor', fn ($q) => $q->where('name', 'like', "%{$this->search}%"))))
            ->when($this->cohort !== '', fn ($q) => $q->whereHas('mentee', fn ($q) => $q->where('cohort_id', $this->cohort)))
            ->when($this->sortBy !== '', fn ($q) => $this->applySorting($q, 'started_at'))
            ->paginate(15);

        $activeMentees = User::active()->role(Role::Mentee->value);

        return view('livewire.admin.mentorships.index', [
            'mentorships' => $mentorships,
            'cohorts' => Cohort::orderBy('name')->get(['id', 'name']),
            'unassigned' => (clone $activeMentees)->whereDoesntHave('activeMentorship')->orderBy('name')->get(['id', 'name']),
            'mentees' => (clone $activeMentees)->with('activeMentorship.mentor:id,name')->orderBy('name')->get(['id', 'name']),
            'mentors' => User::active()->role(Role::Mentor->value)->withCount(['mentorMentorships as active_mentees_count' => fn ($q) => $q->active()])->orderBy('name')->get(['id', 'name']),
            'ending' => $this->endingId ? Mentorship::with(['mentor', 'mentee'])->find($this->endingId) : null,
        ])->title(__('Mentorships'));
    }
}
