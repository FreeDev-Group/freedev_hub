<?php

namespace App\Livewire\Reviews;

use App\Enums\Permission;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Support\ReviewQueue;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Url;
use Livewire\Component;
use Livewire\WithPagination;

class Index extends Component
{
    use WithPagination;

    #[Url(except: 'pending')]
    public string $tab = 'pending';

    #[Url(except: '')]
    public string $type = '';

    #[Url(except: '')]
    public string $search = '';

    #[Url(except: '')]
    public string $order = '';

    public function mount(): void
    {
        abort_unless(Auth::user()->can(Permission::ReviewSubmissions->value), 403);
    }

    public function updated(string $property): void
    {
        if (in_array($property, ['tab', 'type', 'search', 'order'], true)) {
            $this->resetPage();
        }
    }

    public function clearFilters(): void
    {
        $this->reset('type', 'search', 'order');
        $this->resetPage();
    }

    public function render(): View
    {
        $user = Auth::user();

        $query = $this->tab === 'reviewed'
            ? Submission::whereHas('review', fn ($q) => $q->where('reviewer_id', $user->id))->with('review')
            : ReviewQueue::pendingFor($user);

        $submissions = $query
            ->when(in_array($this->type, ['task', 'training_assignment'], true), fn ($q) => $q->where('submittable_type', $this->type))
            ->with(['submitter', 'submittable' => fn (MorphTo $morph) => $morph->morphWith([
                Task::class => ['project:id,name'],
                TrainingAssignment::class => ['training:id,title'],
            ])])
            ->when($this->search !== '', fn ($q) => $q->whereHas('submitter', fn ($q) => $q->where('name', 'like', "%{$this->search}%")))
            ->withCount('evidences')
            ->orderBy($this->tab === 'reviewed' ? 'updated_at' : 'submitted_at', match ($this->order) {
                'newest' => 'desc',
                'oldest' => 'asc',
                default => $this->tab === 'reviewed' ? 'desc' : 'asc',
            })
            ->paginate(15);

        return view('livewire.reviews.index', [
            'submissions' => $submissions,
            'pendingCount' => ReviewQueue::pendingFor($user)->count(),
            'filtered' => $this->type !== '' || $this->search !== '' || $this->order !== '',
        ])->title(__('Review center'));
    }
}
