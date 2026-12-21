<?php

namespace App\Livewire\Plans;

use App\Actions\Communication\OpenPlanDiscussion;
use App\Actions\Plans\AddPlanNote;
use App\Actions\Plans\ChangePlanStatus;
use App\Actions\Plans\SaveDevelopmentPlan;
use App\Actions\Plans\SavePlanItem;
use App\Actions\Training\AssignTraining;
use App\Enums\CompetencyLevel;
use App\Enums\Feature;
use App\Enums\PlanItemType;
use App\Enums\PlanStatus;
use App\Models\DevelopmentPlan;
use App\Models\LearningPath;
use App\Models\SkillCategory;
use App\Models\Training;
use App\Services\Communication\CommunicationAccess;
use App\Services\Mentorship\AchievementEvaluator;
use App\Services\System\Features;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Livewire\Attributes\Locked;
use Livewire\Component;

class Show extends Component
{
    #[Locked]
    public DevelopmentPlan $plan;

    /** @var array<string, string> plan content form */
    public array $form = [];

    public string $itemType = 'goal';

    public string $itemId = '';

    public string $targetLevel = '3';

    public string $itemTargetOn = '';

    public string $itemNote = '';

    public bool $assignNow = false;

    public string $statusTarget = '';

    public string $closingNote = '';

    public string $note = '';

    public const FIELDS = ['title', 'description', 'short_term_objectives', 'long_term_objectives', 'success_criteria', 'recommendations', 'starts_on', 'target_on', 'initial_assessment_id'];

    public function mount(DevelopmentPlan $plan): void
    {
        $this->authorize('view', $plan);
        $this->plan = $plan;
    }

    public function edit(): void
    {
        $this->authorize('update', $this->plan);
        $this->resetValidation();
        $this->form = collect(self::FIELDS)->mapWithKeys(fn ($f) => [$f => match (true) {
            in_array($f, ['starts_on', 'target_on'], true) => (string) $this->plan->{$f}?->toDateString(),
            default => (string) $this->plan->{$f},
        }])->all();
        Flux::modal('edit-plan')->show();
    }

    public function save(SaveDevelopmentPlan $action): void
    {
        $this->authorize('update', $this->plan);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->plan->mentee, $this->plan, $this->form);
        Flux::modal('edit-plan')->close();
        Flux::toast(__('Plan saved.'), variant: 'success');
    }

    public function addItem(): void
    {
        $this->authorize('update', $this->plan);
        $this->resetValidation();
        $this->reset('itemId', 'itemTargetOn', 'itemNote', 'assignNow');
        $this->targetLevel = (string) CompetencyLevel::Autonomous->value;
        Flux::modal('plan-item')->show();
    }

    public function updatedItemType(): void
    {
        $this->reset('itemId', 'assignNow');
    }

    public function saveItem(SavePlanItem $action, AssignTraining $assign): void
    {
        $this->authorize('update', $this->plan);
        $this->resetErrorBag();
        $user = Auth::user();

        $action->handle($user, $this->plan, [
            'item_type' => $this->itemType, 'item_id' => $this->itemId === '' ? null : (int) $this->itemId,
            'target_level' => $this->targetLevel === '' ? null : (int) $this->targetLevel,
            'target_on' => $this->itemTargetOn, 'note' => $this->itemNote,
        ]);

        // Reuses the training assignment workflow (idempotent: already assigned training is skipped).
        if ($this->assignNow && in_array($this->itemType, [PlanItemType::Training->value, PlanItemType::LearningPath->value], true)
            && $user->can('assignTraining', $this->plan->mentee)) {
            $model = $this->itemType === PlanItemType::Training->value ? Training::findOrFail($this->itemId) : LearningPath::findOrFail($this->itemId);
            rescue(fn () => $assign->handle($user, $this->plan->mentee, $model, $this->itemTargetOn ?: null), report: false);
        }

        Flux::modal('plan-item')->close();
        Flux::toast(__('Item added to the plan.'), variant: 'success');
    }

    public function removeItem(int $id): void
    {
        $this->authorize('update', $this->plan);
        $this->plan->items()->whereKey($id)->delete();
        Flux::toast(__('Item removed from the plan.'));
    }

    public function askStatus(string $status): void
    {
        $this->authorize('changeStatus', $this->plan);
        $this->statusTarget = PlanStatus::from($status)->value;
        $this->reset('closingNote');
        $this->resetValidation();
        Flux::modal('plan-status')->show();
    }

    public function changeStatus(ChangePlanStatus $action): void
    {
        $this->authorize('changeStatus', $this->plan);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->plan, PlanStatus::from($this->statusTarget), $this->closingNote);
        Flux::modal('plan-status')->close();
        Flux::toast(__('Plan status updated.'), variant: 'success');
    }

    public function addNote(AddPlanNote $action): void
    {
        $this->authorize('comment', $this->plan);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->plan, $this->note);
        $this->reset('note');
        Flux::toast(__('Message added.'), variant: 'success');
    }

    /** Discussion between the mentee and their mentor about this plan (Phase 14). */
    public function discuss(OpenPlanDiscussion $action): void
    {
        $conversation = $action->handle(Auth::user(), $this->plan);
        $this->redirectRoute('messages.index', $conversation, navigate: true);
    }

    public function render(AchievementEvaluator $evaluator, CommunicationAccess $access): View
    {
        $plan = $this->plan->load(['mentee.cohort', 'author', 'closer', 'items', 'initialAssessment', 'notes' => fn ($q) => $q->with('author')->latest()]);
        $user = Auth::user();
        $canUpdate = $user->can('update', $plan);
        $mentee = $plan->mentee;

        return view('livewire.plans.show', [
            'progress' => $evaluator->progress($plan->items, $mentee->id),
            'described' => $evaluator->describe($plan->items),
            'canUpdate' => $canUpdate,
            'canChangeStatus' => $user->can('changeStatus', $plan),
            'canComment' => $user->can('comment', $plan),
            'isMentee' => $user->is($mentee),
            'options' => $canUpdate ? [
                'goal' => $mentee->developmentGoals()->orderBy('title')->get(['id', 'title']),
                'skill' => SkillCategory::with(['skills' => fn ($q) => $q->available()->orderBy('name')])->orderBy('position')->get(),
                'training' => Training::available()->orderBy('title')->get(['id', 'title']),
                'learning_path' => app(Features::class)->enabled(Feature::LearningPaths) ? LearningPath::orderBy('name')->get(['id', 'name']) : collect(),
                'task' => $mentee->assignedTasks()->with('project:id,name')->orderBy('title')->get(['tasks.id', 'tasks.title', 'tasks.project_id']),
                'project' => $mentee->projects()->orderBy('name')->get(['projects.id', 'projects.name']),
            ] : [],
            'assessments' => $canUpdate ? $mentee->initialAssessments()->published()->latest('assessed_on')->get(['id', 'assessed_on']) : collect(),
            'itemTypes' => PlanItemType::cases(),
            'levels' => CompetencyLevel::cases(),
            'canAssign' => $user->can('assignTraining', $mentee),
            'canDiscuss' => $access->canMessage($user) && ($user->is($mentee) ? $plan->status !== PlanStatus::Draft : $user->can('manageGoals', $mentee)),
        ])->title($plan->title);
    }
}
