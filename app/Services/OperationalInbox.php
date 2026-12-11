<?php

namespace App\Services;

use App\Actions\Mentorship\SubmitWeeklyReport;
use App\Enums\AccountStatus;
use App\Enums\Feature;
use App\Enums\HealthStatus;
use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\WorkStatus;
use App\Livewire\Evaluations\Index as EvaluationIndex;
use App\Models\Project;
use App\Models\Submission;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Models\WeeklyReport;
use App\Services\System\Features;
use App\Services\System\HealthMonitor;
use App\Support\ReviewQueue;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Cache;

/**
 * Items that need the user's attention, derived from live workflow data
 * (nothing is stored). Sections depend on the user's role.
 */
class OperationalInbox
{
    public const LIMIT = 10;

    public function __construct(protected Features $features) {}

    /**
     * @return list<array{key: string, label: string, icon: string, count: int, url: ?string, items: Collection<int, array{title: string, subtitle: ?string, url: string, tone: string}>}>
     */
    public function sections(User $user): array
    {
        $sections = match ($user->primaryRole()) {
            Role::Mentor => $this->mentor($user),
            Role::Mentee => $this->mentee($user),
            Role::Admin => $this->admin(),
            Role::SuperAdmin => $this->superAdmin(),
            null => [],
        };

        return array_values(array_filter($sections, fn (array $s) => $s['count'] > 0));
    }

    /**
     * Total number of open items, cached briefly for the top bar badge.
     */
    public function count(User $user): int
    {
        return Cache::remember("inbox-count:{$user->id}", 60, fn () => array_sum(array_column($this->sections($user), 'count')));
    }

    public static function forget(User $user): void
    {
        Cache::forget("inbox-count:{$user->id}");
    }

    /** @return list<array<string, mixed>> */
    protected function mentor(User $mentor): array
    {
        $menteeIds = $mentor->mentorMentorships()->active()->pluck('mentee_id');
        $ledTasks = fn () => Task::query()
            ->whereHas('project.memberships', fn ($q) => $q->where('user_id', $mentor->id)->where('role', ProjectRole::Lead))
            ->where('status', '!=', WorkStatus::Validated)
            ->with('project:id,name');

        $pending = ReviewQueue::pendingFor($mentor);
        $blocked = $ledTasks()->whereNotNull('blocked_at');
        $overdue = $ledTasks()->whereNull('blocked_at')->whereDate('due_on', '<', today());
        $evaluations = EvaluationIndex::rowsFor($mentor)->reject(fn ($r) => $r['evaluation']?->isPublished())->values();

        $sections = [
            $this->section('reviews', __('Awaiting your review'), 'check-badge', (clone $pending)->count(), route('reviews.index'),
                $pending->with(['submitter:id,name', 'submittable' => fn (MorphTo $m) => $m->morphWith([
                    Task::class => ['project:id,name'],
                    TrainingAssignment::class => ['training:id,title'],
                ])])->oldest('submitted_at')->limit(self::LIMIT)->get()
                    ->map(fn (Submission $s) => $this->item($s->submittable->reviewTitle(), $s->submitter->name.' · '.$s->submitted_at->diffForHumans(), route('reviews.show', $s), 'blue'))),
            $this->section('blocked', __('Blocked tasks'), 'hand-raised', (clone $blocked)->count(), null,
                $this->tasks($blocked->latest('blocked_at'), 'red', fn (Task $t) => $t->project->name.' · '.str($t->blocked_reason)->limit(60))),
            $this->section('overdue', __('Overdue tasks'), 'clock', (clone $overdue)->count(), null,
                $this->tasks($overdue->orderBy('due_on'), 'amber', fn (Task $t) => $t->project->name.' · '.__('Due :date', ['date' => $t->due_on->isoFormat('ll')]))),
            $this->section('evaluations', __('Evaluations to write'), 'clipboard-document-check', $evaluations->count(), route('evaluations.index'),
                $evaluations->take(self::LIMIT)->map(fn ($r) => $this->item($r['mentee']->name, $r['project']->name, $r['evaluation'] ? route('evaluations.show', $r['evaluation']) : route('projects.show', ['project' => $r['project'], 'tab' => 'evaluations']), 'violet'))),
        ];

        // Own mentees whose invitation could not be delivered or expired: resend from Mentees.
        $invitations = User::whereIn('id', $menteeIds)->where(fn ($q) => $q
            ->withAccountStatus(AccountStatus::DeliveryFailed)
            ->orWhere(fn ($q) => $q->withAccountStatus(AccountStatus::InvitationExpired)));
        $sections[] = $this->section('invitations', __('Invitations to resend'), 'envelope', (clone $invitations)->count(), route('mentees.index'),
            $invitations->orderBy('name')->limit(self::LIMIT)->get()
                ->map(fn (User $u) => $this->item($u->name, $u->accountStatus()->label(), route('mentees.index', ['search' => $u->email]), $u->invitation_failed_at ? 'red' : 'amber')));

        if ($this->features->enabled(Feature::WeeklyReports)) {
            $reports = WeeklyReport::whereIn('mentee_id', $menteeIds)->whereNull('reviewed_at');
            $sections[] = $this->section('reports', __('Weekly reports to read'), 'document-text', (clone $reports)->count(), route('mentees.index'),
                $reports->with('mentee:id,name')->latest('week_start')->limit(self::LIMIT)->get()
                    ->map(fn (WeeklyReport $r) => $this->item($r->mentee->name, __('Week of :date', ['date' => $r->week_start->isoFormat('ll')]), route('mentees.show', $r->mentee_id), 'zinc')));
        }

        return $sections;
    }

    /** @return list<array<string, mixed>> */
    protected function mentee(User $mentee): array
    {
        $tasks = fn () => Task::whereHas('assignees', fn ($q) => $q->whereKey($mentee->id))->with('project:id,name');
        $trainings = fn () => $mentee->trainingAssignments()->getQuery()->with('training:id,title');
        $open = [WorkStatus::Assigned, WorkStatus::InProgress, WorkStatus::ChangesRequested];

        $changes = $tasks()->where('status', WorkStatus::ChangesRequested)->get()
            ->map(fn (Task $t) => $this->item($t->title, $t->project->name, $this->taskUrl($t), 'amber'))
            ->concat($trainings()->where('status', WorkStatus::ChangesRequested)->get()
                ->map(fn (TrainingAssignment $a) => $this->item($a->training->title, __('Training'), route('trainings.index', ['tab' => 'mine']), 'amber')));

        $overdue = $tasks()->whereIn('status', $open)->whereDate('due_on', '<', today())->orderBy('due_on')->get()
            ->map(fn (Task $t) => $this->item($t->title, $t->project->name.' · '.__('Due :date', ['date' => $t->due_on->isoFormat('ll')]), $this->taskUrl($t), 'red'))
            ->concat($trainings()->whereIn('status', $open)->whereDate('due_on', '<', today())->orderBy('due_on')->get()
                ->map(fn (TrainingAssignment $a) => $this->item($a->training->title, __('Training').' · '.__('Due :date', ['date' => $a->due_on->isoFormat('ll')]), route('trainings.index', ['tab' => 'mine']), 'red')));

        $toStart = $tasks()->where('status', WorkStatus::Assigned)->orderByRaw('due_on is null')->orderBy('due_on')->get()
            ->map(fn (Task $t) => $this->item($t->title, $t->project->name, $this->taskUrl($t), 'zinc'))
            ->concat($trainings()->where('status', WorkStatus::Assigned)->get()
                ->map(fn (TrainingAssignment $a) => $this->item($a->training->title, __('Training'), route('trainings.index', ['tab' => 'mine']), 'zinc')));

        $sections = [
            $this->section('changes', __('Changes requested'), 'arrow-uturn-left', $changes->count(), null, $changes->take(self::LIMIT)),
            $this->section('overdue', __('Overdue'), 'clock', $overdue->count(), null, $overdue->take(self::LIMIT)),
            $this->section('assigned', __('Not started yet'), 'play', $toStart->count(), null, $toStart->take(self::LIMIT)),
        ];

        if ($this->features->enabled(Feature::WeeklyReports)
            && ! $mentee->weeklyReports()->whereDate('week_start', SubmitWeeklyReport::currentWeek())->exists()) {
            $sections[] = $this->section('report', __('Weekly report'), 'document-text', 1, route('reports.index'),
                collect([$this->item(__('This week\'s report is not written yet'), __('Week of :date', ['date' => SubmitWeeklyReport::currentWeek()->isoFormat('ll')]), route('reports.index'), 'blue')]));
        }

        return $sections;
    }

    /** @return list<array<string, mixed>> */
    protected function admin(): array
    {
        $unassigned = User::active()->role(Role::Mentee->value)->whereDoesntHave('activeMentorship');
        $lateProjects = Project::whereIn('status', [ProjectStatus::Active, ProjectStatus::Planning])->whereDate('due_on', '<', today());

        return [
            $this->section('unassigned', __('Mentees without a mentor'), 'user-minus', (clone $unassigned)->count(), route('admin.mentorships.index'),
                $unassigned->orderBy('name')->limit(self::LIMIT)->get()->map(fn (User $u) => $this->item($u->name, $u->email, route('admin.mentorships.index'), 'amber'))),
            $this->section('projects', __('Projects past their due date'), 'folder', (clone $lateProjects)->count(), route('projects.index'),
                $lateProjects->orderBy('due_on')->limit(self::LIMIT)->get()->map(fn (Project $p) => $this->item($p->name, __('Due :date', ['date' => $p->due_on->isoFormat('ll')]), route('projects.show', $p), 'red'))),
        ];
    }

    /** @return list<array<string, mixed>> */
    protected function superAdmin(): array
    {
        $issues = app(HealthMonitor::class)->latest()->filter(fn ($c) => in_array($c->status, [HealthStatus::Warning, HealthStatus::Failing], true));

        return [
            $this->section('health', __('System health'), 'heart', $issues->count(), route('system.health'),
                $issues->values()->map(fn ($c) => $this->item(str($c->check)->headline()->toString(), $c->summary, route('system.health'), $c->status === HealthStatus::Failing ? 'red' : 'amber'))),
        ];
    }

    /**
     * @param  Builder<Task>  $query
     */
    protected function tasks(Builder $query, string $tone, \Closure $subtitle): Collection
    {
        return $query->limit(self::LIMIT)->get()->map(fn (Task $t) => $this->item($t->title, $subtitle($t), $this->taskUrl($t), $tone));
    }

    protected function taskUrl(Task $task): string
    {
        return route('projects.show', ['project' => $task->project_id, 'task' => $task->id]);
    }

    /** @return array<string, mixed> */
    protected function section(string $key, string $label, string $icon, int $count, ?string $url, Collection $items): array
    {
        return compact('key', 'label', 'icon', 'count', 'url', 'items');
    }

    /** @return array{title: string, subtitle: ?string, url: string, tone: string} */
    protected function item(string $title, ?string $subtitle, string $url, string $tone): array
    {
        return compact('title', 'subtitle', 'url', 'tone');
    }
}
