<?php

namespace App\Http\Controllers;

use App\Enums\GoalStatus;
use App\Enums\ProjectRole;
use App\Enums\Role;
use App\Enums\WorkStatus;
use App\Livewire\Evaluations\Index as EvaluationIndex;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\MenteeProgress;
use App\Services\Mentorship\MentorshipOverview;
use App\Services\PlatformAnalytics;
use App\Support\ReviewQueue;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): View|RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();

        return match ($user->primaryRole()) {
            Role::SuperAdmin => redirect()->route('system.dashboard'),
            Role::Admin => $this->admin(app(PlatformAnalytics::class))->with('mentorship11', app(MentorshipOverview::class)->admin($user)),
            Role::Mentor => $this->mentor($user)->with('mentorship11', app(MentorshipOverview::class)->mentor($user)),
            Role::Mentee => $this->mentee($user)->with('mentorship11', app(MentorshipOverview::class)->mentee($user)),
            null => view('dashboard.unassigned'),
        };
    }

    protected function admin(PlatformAnalytics $analytics): View
    {
        $roleCounts = User::query()
            ->join('model_has_roles', function ($join) {
                $join->on('users.id', '=', 'model_has_roles.model_id')
                    ->where('model_has_roles.model_type', (new User)->getMorphClass());
            })
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->selectRaw('roles.name as role, count(*) as total')
            ->groupBy('roles.name')
            ->pluck('total', 'role');

        return view('dashboard.admin', [
            'stats' => [
                'users' => User::count(),
                'inactive' => User::where('is_active', false)->count(),
                'mentors' => (int) $roleCounts->get(Role::Mentor->value, 0),
                'mentees' => (int) $roleCounts->get(Role::Mentee->value, 0),
            ],
            'recentUsers' => User::with('roles')->latest()->limit(6)->get(),
            'mentorship' => $analytics->mentorship(),
            'cohorts' => $analytics->cohorts(),
            'projectStatuses' => $analytics->projectStatuses(),
            'skillsChart' => $analytics->skillsChart(),
            'performanceChart' => $analytics->performanceChart(),
        ]);
    }

    protected function mentor(User $mentor): View
    {
        $menteeIds = $mentor->mentorMentorships()->active()->pluck('mentee_id');

        $pendingQuery = ReviewQueue::pendingFor($mentor);

        return view('dashboard.mentor', [
            'pendingReviewCount' => (clone $pendingQuery)->count(),
            'pendingReviews' => $pendingQuery->with(['submitter', 'submittable' => fn ($morph) => $morph->morphWith([
                Task::class => ['project:id,name'],
                TrainingAssignment::class => ['training:id,title'],
            ])])->oldest('submitted_at')->limit(5)->get(),
            'mentees' => $mentees = User::whereIn('id', $menteeIds)->with('cohort')->orderBy('name')->limit(8)->get(),
            'progression' => app(MenteeProgress::class)->summaries($mentees->pluck('id')),
            'attentionTasks' => Task::query()
                ->whereHas('project.memberships', fn ($q) => $q->where('user_id', $mentor->id)->where('role', ProjectRole::Lead))
                ->where('status', '!=', WorkStatus::Validated)
                ->where(fn ($q) => $q->whereNotNull('blocked_at')->orWhereDate('due_on', '<', today()))
                ->with(['project:id,name', 'assignees:id,name'])
                ->orderByRaw('blocked_at is null')
                ->orderBy('due_on')
                ->limit(6)
                ->get(),
            'menteeCount' => $menteeIds->count(),
            'pendingEvaluations' => EvaluationIndex::rowsFor($mentor)->reject(fn ($r) => $r['evaluation']?->isPublished())->take(5)->values(),
            'pendingReports' => WeeklyReport::whereIn('mentee_id', $menteeIds)
                ->whereNull('reviewed_at')
                ->with('mentee')
                ->latest('week_start')
                ->limit(6)
                ->get(),
        ]);
    }

    protected function mentee(User $mentee): View
    {
        $progress = app(MenteeProgress::class);
        $validatedTasks = $progress->validatedTasks($mentee);
        $validatedTrainings = $progress->validatedTrainings($mentee);

        return view('dashboard.mentee', [
            'learning' => [
                'trainings' => $validatedTrainings->count(),
                'trainings_total' => $mentee->trainingAssignments()->count(),
                'tasks' => $validatedTasks->count(),
                'tasks_total' => $mentee->assignedTasks()->count(),
            ],
            'achievements' => $progress->timeline($mentee, $validatedTasks, $validatedTrainings, $progress->evaluations($mentee), 5),
            'mentor' => $mentee->activeMentorship()->with('mentor')->first()?->mentor,
            'tasks' => $mentee->assignedTasks()
                ->whereIn('status', WorkStatus::open())
                ->with('project:id,name')
                ->orderByRaw('due_on is null')
                ->orderBy('due_on')
                ->limit(5)
                ->get(),
            'trainings' => $mentee->trainingAssignments()
                ->whereIn('status', WorkStatus::open())
                ->with('training')
                ->orderByRaw('due_on is null')
                ->orderBy('due_on')
                ->limit(5)
                ->get(),
            'evaluations' => $mentee->projectEvaluations()
                ->published()
                ->with('project:id,name')
                ->latest('published_at')
                ->limit(5)
                ->get(),
            'goals' => $mentee->developmentGoals()
                ->whereIn('status', [GoalStatus::Open, GoalStatus::InProgress])
                ->orderByRaw('due_on is null')
                ->orderBy('due_on')
                ->limit(5)
                ->get(),
        ]);
    }
}
