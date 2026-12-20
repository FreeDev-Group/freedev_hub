<?php

namespace App\Services\Mentorship;

use App\Enums\AlertState;
use App\Enums\EngagementStatus;
use App\Enums\ObjectiveStatus;
use App\Enums\PlanStatus;
use App\Models\CohortObjective;
use App\Models\DevelopmentPlan;
use App\Models\EngagementAlert;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\MenteeOnboarding;
use App\Models\User;

/**
 * Dashboard figures for Phase 11 modules. Every number is counted from stored records
 * (or computed by the same services as the module pages); nothing is estimated.
 */
class MentorshipOverview
{
    public function __construct(
        protected MentorshipScope $scope,
        protected OnboardingProgress $onboarding,
        protected AchievementEvaluator $evaluator,
        protected EngagementMonitor $engagement,
        protected CohortProgress $cohorts,
    ) {}

    public function admin(User $admin): array
    {
        $tracked = MenteeOnboarding::tracked()->whereHas('mentee', fn ($q) => $q->where('is_active', true));
        $objectives = CohortObjective::where('status', ObjectiveStatus::Active)->with(['cohort:id,name', 'items'])->orderByRaw('due_on is null')->orderBy('due_on')->limit(5)->get();

        return [
            'onboarding' => [
                'in_progress' => (clone $tracked)->whereNull('completed_at')->count(),
                'delayed' => (clone $tracked)->whereNull('completed_at')->whereDate('due_on', '<', today())->count(),
                'completed' => (clone $tracked)->whereNotNull('completed_at')->count(),
            ],
            'alerts' => EngagementAlert::unresolved()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'followUp' => EngagementAlert::unresolved()->whereIn('status', [EngagementStatus::FollowUpRequired, EngagementStatus::Inactive])
                ->with('mentee:id,name')->latest('detected_at')->limit(5)->get(),
            'plans' => DevelopmentPlan::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status'),
            'meetings' => Meeting::upcoming()->with('organizer:id,name')->withCount('participants')->orderBy('starts_at')->limit(5)->get(),
            'meetingsThisWeek' => Meeting::upcoming()->where('starts_at', '<=', now()->addDays(7))->count(),
            'objectives' => $objectives,
            'objectiveProgress' => $this->cohorts->forObjectives($objectives),
        ];
    }

    public function mentor(User $mentor): array
    {
        $mentees = $this->scope->mentees($mentor)->with('onboarding')->orderBy('name')->get();
        $onboarding = $this->onboarding->summaries($mentees)->reject(fn ($s) => $s['completed']);
        $plans = DevelopmentPlan::whereIn('mentee_id', $mentees->pluck('id'))->where('status', PlanStatus::Active)->with(['mentee:id,name', 'items'])->latest('updated_at')->limit(5)->get();
        $engagement = $this->engagement->assess($mentees->whereNotNull('activated_at')->values());
        $cohortIds = $this->scope->cohortIds($mentor);

        return [
            'onboarding' => $onboarding->take(5)->map(fn ($s) => $s + ['mentee' => $mentees->firstWhere('id', $s['onboarding']->mentee_id)]),
            'onboardingCount' => $onboarding->count(),
            'plans' => $plans,
            'planProgress' => $plans->mapWithKeys(fn ($p) => [$p->id => $this->evaluator->progress($p->items, $p->mentee_id)]),
            'meetings' => Meeting::involving($mentor)->upcoming()->with('participants:id,name')->orderBy('starts_at')->limit(5)->get(),
            'actions' => MeetingActionItem::open()->where(fn ($q) => $q->where('assignee_id', $mentor->id)->orWhere('created_by', $mentor->id))
                ->with(['meeting:id,title', 'assignee:id,name'])->orderByRaw('due_on is null')->orderBy('due_on')->limit(5)->get(),
            'attention' => $mentees->filter(fn ($m) => ($engagement[$m->id]['status'] ?? null) && $engagement[$m->id]['status'] !== EngagementStatus::Active)
                ->sortByDesc(fn ($m) => $engagement[$m->id]['status']->severity())->take(5)->values(),
            'engagement' => $engagement,
            'openAlerts' => EngagementAlert::where('state', AlertState::Open)->whereIn('mentee_id', $mentees->pluck('id'))->count(),
            'objectives' => $objectives = CohortObjective::where('status', ObjectiveStatus::Active)->whereIn('cohort_id', $cohortIds)->with(['cohort:id,name', 'items'])->limit(5)->get(),
            'objectiveProgress' => $this->cohorts->forObjectives($objectives),
        ];
    }

    public function mentee(User $mentee): array
    {
        $checklist = $this->onboarding->checklist($mentee);
        $plan = $mentee->developmentPlans()->where('status', PlanStatus::Active)->with('items')->first();

        return [
            'checklist' => $checklist['completed'] ? null : $checklist,
            'plan' => $plan,
            'planProgress' => $plan ? $this->evaluator->progress($plan->items, $mentee->id) : null,
            'meetings' => Meeting::involving($mentee)->upcoming()->with('organizer:id,name')->orderBy('starts_at')->limit(5)->get(),
            'actions' => MeetingActionItem::open()->where('assignee_id', $mentee->id)
                ->whereHas('meeting.report', fn ($q) => $q->where('status', 'published'))
                ->with('meeting:id,title')->orderByRaw('due_on is null')->orderBy('due_on')->limit(5)->get(),
        ];
    }
}
