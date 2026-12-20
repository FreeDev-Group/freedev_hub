<?php

namespace App\Services;

use App\Enums\GoalStatus;
use App\Enums\MeetingStatus;
use App\Enums\Permission;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Enums\WorkStatus;
use App\Models\Cohort;
use App\Models\DevelopmentGoal;
use App\Models\Meeting;
use App\Models\Milestone;
use App\Models\Project;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Support\UserTime;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

/**
 * Calendar view over existing dated records (no event data is duplicated).
 * Every source is limited to what the user may already see elsewhere.
 */
class CalendarEvents
{
    public const MAX_PER_TYPE = 300;

    /**
     * @return array<string, string> type => label
     */
    public static function types(): array
    {
        return [
            'task' => __('Task deadlines'),
            'milestone' => __('Milestones'),
            'project' => __('Project deadlines'),
            'training' => __('Training deadlines'),
            'goal' => __('Development goals'),
            'cohort' => __('Cohort dates'),
            'meeting' => __('Mentor meetings'),
        ];
    }

    /**
     * Dot colour classes per type (literal strings so Tailwind compiles them).
     *
     * @return array<string, string>
     */
    public static function colors(): array
    {
        return ['task' => 'bg-blue-500', 'milestone' => 'bg-violet-500', 'project' => 'bg-zinc-500', 'training' => 'bg-emerald-500', 'goal' => 'bg-amber-500', 'cohort' => 'bg-sky-500', 'meeting' => 'bg-rose-500'];
    }

    /**
     * Types available to the user (empty when the calendar has nothing to show).
     *
     * @return list<string>
     */
    public function availableTypes(User $user): array
    {
        $projects = $user->can(Permission::ViewProjects->value);
        $people = $user->hasRoleEnum(Role::Mentee) || $user->can(Permission::ManageMentees->value) || $user->can(Permission::ManageMentorships->value);

        return array_keys(array_filter([
            'task' => $projects,
            'milestone' => $projects,
            'project' => $projects,
            'training' => $people,
            'goal' => $people,
            'cohort' => $user->can(Permission::ManageCohorts->value),
            'meeting' => $user->can('viewAny', Meeting::class),
        ]));
    }

    /**
     * @param  list<string>|null  $only
     * @return Collection<int, array{date: CarbonImmutable, type: string, title: string, subtitle: ?string, url: string, done: bool, overdue: bool}>
     */
    public function between(User $user, CarbonImmutable $from, CarbonImmutable $to, ?array $only = null): Collection
    {
        $types = array_values(array_intersect($this->availableTypes($user), $only ?? array_keys(self::types())));
        // Full-day bounds: SQLite stores date casts as "Y-m-d 00:00:00", which a plain end date would exclude.
        $range = [$from->startOfDay()->toDateTimeString(), $to->endOfDay()->toDateTimeString()];
        $events = collect();

        if (in_array('task', $types, true)) {
            $events = $events->concat($this->tasks($user)->whereBetween('due_on', $range)->with('project:id,name')->limit(self::MAX_PER_TYPE)->get()
                ->map(fn (Task $t) => $this->event($t->due_on, 'task', $t->title, $t->project->name, route('projects.show', ['project' => $t->project_id, 'task' => $t->id]), $t->status === WorkStatus::Validated, $t->isOverdue())));
        }

        if (in_array('milestone', $types, true)) {
            $events = $events->concat(Milestone::whereIn('project_id', $this->projects($user)->select('id'))->whereBetween('due_on', $range)->with('project:id,name')->limit(self::MAX_PER_TYPE)->get()
                ->map(fn (Milestone $m) => $this->event($m->due_on, 'milestone', $m->title, $m->project->name, route('projects.show', ['project' => $m->project_id, 'tab' => 'milestones']), $m->completed_at !== null, $m->isOverdue())));
        }

        if (in_array('project', $types, true)) {
            $events = $events->concat($this->projects($user)->whereBetween('due_on', $range)->limit(self::MAX_PER_TYPE)->get()
                ->map(fn (Project $p) => $this->event($p->due_on, 'project', $p->name, $p->status->label(), route('projects.show', $p), $p->status === ProjectStatus::Completed, false)));
        }

        if (in_array('training', $types, true)) {
            $events = $events->concat($this->forMentees(TrainingAssignment::query(), $user)->whereBetween('due_on', $range)->with(['training:id,title', 'mentee:id,name'])->limit(self::MAX_PER_TYPE)->get()
                ->map(fn (TrainingAssignment $a) => $this->event($a->due_on, 'training', $a->training->title, $a->mentee_id === $user->id ? __('Training') : $a->mentee->name,
                    $a->mentee_id === $user->id ? route('trainings.index', ['tab' => 'mine']) : route('mentees.show', ['mentee' => $a->mentee_id, 'tab' => 'training']),
                    $a->status === WorkStatus::Validated, $a->isOverdue())));
        }

        if (in_array('goal', $types, true)) {
            $events = $events->concat($this->forMentees(DevelopmentGoal::query(), $user)->whereBetween('due_on', $range)->with('mentee:id,name')->limit(self::MAX_PER_TYPE)->get()
                ->map(fn (DevelopmentGoal $g) => $this->event($g->due_on, 'goal', $g->title, $g->mentee_id === $user->id ? __('Development goal') : $g->mentee->name,
                    $g->mentee_id === $user->id ? route('progress.show') : route('mentees.show', $g->mentee_id),
                    in_array($g->status, [GoalStatus::Achieved, GoalStatus::Dropped], true), $g->isOverdue())));
        }

        if (in_array('cohort', $types, true)) {
            $cohorts = Cohort::where(fn ($q) => $q->whereBetween('starts_on', $range)->orWhereBetween('ends_on', $range))->limit(self::MAX_PER_TYPE)->get();
            foreach ($cohorts as $cohort) {
                foreach (['starts_on' => __('Cohort starts'), 'ends_on' => __('Cohort ends')] as $field => $label) {
                    if ($cohort->{$field} && $cohort->{$field}->between($from, $to)) {
                        $events->push($this->event($cohort->{$field}, 'cohort', $cohort->name, $label, route('admin.cohorts.index', ['search' => $cohort->name]), false, false));
                    }
                }
            }
        }

        if (in_array('meeting', $types, true)) {
            // Meetings the user organizes or attends, on the day they start in the user's time zone.
            $events = $events->concat(Meeting::involving($user)->where('status', '!=', MeetingStatus::Cancelled)
                ->where('starts_at', '<=', $to->endOfDay()->addDay()->toDateTimeString())->where('ends_at', '>=', $from->startOfDay()->subDay()->toDateTimeString())
                ->limit(self::MAX_PER_TYPE)->get()
                ->map(fn (Meeting $m) => [$m, UserTime::local($m->starts_at, $user)])
                ->filter(fn ($pair) => $pair[1]->between($from->startOfDay(), $to->endOfDay()))
                ->map(fn ($pair) => $this->event($pair[1]->toDateString(), 'meeting', $pair[0]->title, $pair[1]->format('H:i').' · '.$pair[0]->type->label(),
                    route('meetings.show', $pair[0]), $pair[0]->status === MeetingStatus::Completed, false)));
        }

        return $events->sortBy([fn ($a, $b) => $a['date'] <=> $b['date'], fn ($a, $b) => $a['type'] <=> $b['type']])->values();
    }

    /**
     * @return Builder<Project>
     */
    protected function projects(User $user): Builder
    {
        return Project::query()->unless($user->can(Permission::ViewAllProjects->value), fn ($q) => $q->forMember($user));
    }

    /**
     * Mentees see the tasks assigned to them; others see tasks of visible projects.
     *
     * @return Builder<Task>
     */
    protected function tasks(User $user): Builder
    {
        return $user->hasRoleEnum(Role::Mentee)
            ? Task::whereHas('assignees', fn ($q) => $q->whereKey($user->id))
            : Task::whereIn('project_id', $this->projects($user)->select('id'));
    }

    /**
     * Mentee records: own (mentee), active mentees (mentor) or all (mentorship admins).
     *
     * @template TModel of \Illuminate\Database\Eloquent\Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    protected function forMentees(Builder $query, User $user): Builder
    {
        return match (true) {
            $user->hasRoleEnum(Role::Mentee) => $query->where('mentee_id', $user->id),
            $user->can(Permission::ManageMentorships->value) => $query,
            default => $query->whereIn('mentee_id', $user->mentorMentorships()->active()->select('mentee_id')),
        };
    }

    /**
     * @return array{date: CarbonImmutable, type: string, title: string, subtitle: ?string, url: string, done: bool, overdue: bool}
     */
    protected function event($date, string $type, string $title, ?string $subtitle, string $url, bool $done, bool $overdue): array
    {
        return ['date' => CarbonImmutable::parse($date)->startOfDay(), 'type' => $type, 'title' => $title, 'subtitle' => $subtitle, 'url' => $url, 'done' => $done, 'overdue' => $overdue];
    }
}
