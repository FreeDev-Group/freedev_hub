<?php

namespace App\Livewire\Mentees;

use App\Actions\Plans\SaveDevelopmentPlan;
use App\Models\DevelopmentPlan;
use App\Models\User;
use App\Services\Mentorship\AchievementEvaluator;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

/** Development plans on the mentee profile; drafts are visible to the mentor only. */
class Plans extends Component
{
    #[Locked]
    public User $mentee;

    public string $title = '';

    public function mount(User $mentee): void
    {
        $this->authorize('viewMenteeProfile', $mentee);
        $this->mentee = $mentee;
    }

    public function create(SaveDevelopmentPlan $action): void
    {
        $this->authorize('create', [DevelopmentPlan::class, $this->mentee]);
        $plan = $action->handle(Auth::user(), $this->mentee, null, ['title' => $this->title]);
        Flux::modal('new-plan')->close();
        $this->redirectRoute('plans.show', $plan, navigate: true);
    }

    public function render(): View
    {
        $user = Auth::user();
        $plans = $this->mentee->developmentPlans()->with('items')->latest('updated_at')->get()
            ->filter(fn (DevelopmentPlan $p) => $user->can('view', $p->setRelation('mentee', $this->mentee)));
        $evaluator = app(AchievementEvaluator::class);

        return view('livewire.mentees.plans', [
            'plans' => $plans,
            'progress' => $plans->mapWithKeys(fn ($p) => [$p->id => $evaluator->progress($p->items, $this->mentee->id)]),
            'canCreate' => $user->can('create', [DevelopmentPlan::class, $this->mentee]),
        ]);
    }
}
