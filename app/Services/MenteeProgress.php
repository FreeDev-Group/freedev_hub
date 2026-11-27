<?php

namespace App\Services;

use App\Enums\GoalStatus;
use App\Enums\ProjectRole;
use App\Enums\ReviewDecision;
use App\Enums\WorkStatus;
use App\Models\DevelopmentGoal;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\Review;
use App\Models\SkillAssessment;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Models\WeeklyReport;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;

/**
 * Official mentee progression.
 *
 * Built only from mentor-validated work, explicit competency assessments and
 * published evaluations; pending or draft items never count.
 */
class MenteeProgress
{
    /**
     * Latest assessment per skill (the current level).
     *
     * @return Collection<int, SkillAssessment>
     */
    public function competencies(User $mentee): Collection
    {
        $latestIds = SkillAssessment::selectRaw('max(id)')->where('mentee_id', $mentee->id)->groupBy('skill_id');

        return SkillAssessment::whereIn('id', $latestIds)
            ->with(['skill.category', 'assessor:id,name'])
            ->get()
            ->sortBy(fn ($a) => sprintf('%05d|%05d|%s', $a->skill->category->position, $a->skill->skill_category_id, $a->skill->name))
            ->values();
    }

    /** @return Collection<int, Task> */
    public function validatedTasks(User $mentee): Collection
    {
        return $mentee->assignedTasks()
            ->where('status', WorkStatus::Validated)
            ->whereNotNull('validated_at')
            ->with(['project:id,name', 'skills:id,name'])
            ->latest('validated_at')
            ->get();
    }

    /** @return Collection<int, TrainingAssignment> */
    public function validatedTrainings(User $mentee): Collection
    {
        return $mentee->trainingAssignments()
            ->where('status', WorkStatus::Validated)
            ->whereNotNull('validated_at')
            ->with('training:id,title,type')
            ->latest('validated_at')
            ->get();
    }

    /**
     * Published evaluations, oldest first (performance evolution).
     *
     * @return Collection<int, ProjectEvaluation>
     */
    public function evaluations(User $mentee): Collection
    {
        return $mentee->projectEvaluations()
            ->published()
            ->with(['project:id,name', 'scores', 'publisher:id,name'])
            ->oldest('published_at')
            ->get();
    }

    /**
     * Projects the mentee participates in, with the published evaluation if any.
     *
     * @return Collection<int, array{project: Project, evaluation: ?ProjectEvaluation}>
     */
    public function projects(User $mentee, Collection $evaluations): Collection
    {
        return Project::forMember($mentee)
            ->whereHas('memberships', fn ($q) => $q->where('user_id', $mentee->id)->where('role', ProjectRole::Member))
            ->latest('updated_at')
            ->get()
            ->map(fn (Project $project) => ['project' => $project, 'evaluation' => $evaluations->firstWhere('project_id', $project->id)]);
    }

    /**
     * Recent written feedback from mentors: weekly reports, reviews and evaluations.
     *
     * @return Collection<int, array{date: Carbon, author: ?string, context: string, body: string}>
     */
    public function feedback(User $mentee, Collection $evaluations, int $limit = 6): Collection
    {
        $reports = WeeklyReport::where('mentee_id', $mentee->id)
            ->whereNotNull('mentor_feedback')
            ->with('reviewer:id,name')
            ->latest('reviewed_at')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'date' => $r->reviewed_at ?? $r->updated_at,
                'author' => $r->reviewer?->name,
                'context' => __('Weekly report · week of :date', ['date' => $r->week_start->isoFormat('ll')]),
                'body' => $r->mentor_feedback,
            ]);

        $reviews = Review::whereNotNull('feedback')
            ->whereHas('submission', fn ($q) => $q->where('submitted_by', $mentee->id))
            ->with(['reviewer:id,name', 'submission.submittable' => fn ($morph) => $morph->morphWith([TrainingAssignment::class => ['training:id,title']])])
            ->latest('reviewed_at')
            ->limit($limit)
            ->get()
            ->map(fn ($r) => [
                'date' => $r->reviewed_at,
                'author' => $r->reviewer?->name,
                'context' => ($r->decision === ReviewDecision::Approved ? __('Validated') : __('Changes requested')).' · '.$r->submission->submittable?->reviewTitle(),
                'body' => $r->feedback,
            ]);

        $evaluationNotes = $evaluations->filter(fn ($e) => filled($e->recommendations))->map(fn ($e) => [
            'date' => $e->published_at,
            'author' => $e->publisher?->name,
            'context' => __('Evaluation · :project', ['project' => $e->project->name]),
            'body' => $e->recommendations,
        ]);

        return $reports->concat($reviews)->concat($evaluationNotes)->sortByDesc('date')->take($limit)->values();
    }

    /**
     * Achievement timeline, newest first.
     *
     * @return Collection<int, array{date: Carbon, type: string, icon: string, title: string, detail: ?string}>
     */
    public function timeline(User $mentee, Collection $tasks, Collection $trainings, Collection $evaluations, int $limit = 25): Collection
    {
        $assessments = $mentee->skillAssessments()->with('skill:id,name')->latest('assessed_at')->limit($limit)->get();
        $goals = DevelopmentGoal::where('mentee_id', $mentee->id)->where('status', GoalStatus::Achieved)->whereNotNull('achieved_at')->latest('achieved_at')->limit($limit)->get();

        return collect()
            ->concat($tasks->map(fn ($t) => ['date' => $t->validated_at, 'type' => 'task', 'icon' => 'check-circle', 'title' => __('Task validated: :title', ['title' => $t->title]), 'detail' => $t->project->name]))
            ->concat($trainings->map(fn ($a) => ['date' => $a->validated_at, 'type' => 'training', 'icon' => 'academic-cap', 'title' => __('Training validated: :title', ['title' => $a->training->title]), 'detail' => null]))
            ->concat($evaluations->map(fn ($e) => ['date' => $e->published_at, 'type' => 'evaluation', 'icon' => 'clipboard-document-check', 'title' => __('Project evaluated: :project', ['project' => $e->project->name]), 'detail' => __(':score / 100', ['score' => $e->final_score])]))
            ->concat($assessments->map(fn ($a) => ['date' => $a->assessed_at, 'type' => 'competency', 'icon' => 'puzzle-piece', 'title' => __('Competency assessed: :skill', ['skill' => $a->skill->name]), 'detail' => $a->level->value.' · '.$a->level->label()]))
            ->concat($goals->map(fn ($g) => ['date' => $g->achieved_at, 'type' => 'goal', 'icon' => 'flag', 'title' => __('Goal achieved: :title', ['title' => $g->title]), 'detail' => null]))
            ->sortByDesc('date')
            ->take($limit)
            ->values();
    }

    /**
     * Chart.js configuration for the evolution of published scores.
     *
     * @return array<string, mixed>
     */
    public function evolutionChart(Collection $evaluations): array
    {
        return [
            'type' => 'line',
            'labels' => $evaluations->map(fn ($e) => $e->project->name)->all(),
            'datasets' => [['label' => __('Final score'), 'data' => $evaluations->map(fn ($e) => (float) $e->final_score)->all()]],
            'max' => 100,
        ];
    }

    /**
     * Per-mentee progression summary for lists (aggregated queries, no N+1).
     *
     * @param  Collection<int, int>  $menteeIds
     * @return Collection<int, array{tasks: int, trainings: int, trainings_total: int, latest_score: ?string, overdue: int, blocked: int}>
     */
    public function summaries(Collection $menteeIds): Collection
    {
        $ids = $menteeIds->values()->all();

        $tasks = Task::query()
            ->join('task_assignments', 'task_assignments.task_id', '=', 'tasks.id')
            ->whereIn('task_assignments.user_id', $ids)
            ->selectRaw('task_assignments.user_id as mentee_id')
            ->selectRaw('sum(case when tasks.status = ? then 1 else 0 end) as validated', [WorkStatus::Validated->value])
            ->selectRaw('sum(case when tasks.status != ? and tasks.due_on < ? then 1 else 0 end) as overdue', [WorkStatus::Validated->value, today()->toDateString()])
            ->selectRaw('sum(case when tasks.status != ? and tasks.blocked_at is not null then 1 else 0 end) as blocked', [WorkStatus::Validated->value])
            ->groupBy('task_assignments.user_id')
            ->get()->keyBy('mentee_id');

        $trainings = TrainingAssignment::whereIn('mentee_id', $ids)
            ->selectRaw('mentee_id, count(*) as total, sum(case when status = ? then 1 else 0 end) as validated', [WorkStatus::Validated->value])
            ->groupBy('mentee_id')
            ->get()->keyBy('mentee_id');

        $scores = ProjectEvaluation::published()->whereIn('mentee_id', $ids)
            ->orderBy('published_at')
            ->get(['mentee_id', 'final_score'])
            ->groupBy('mentee_id')
            ->map(fn ($rows) => $rows->last()->final_score);

        return collect($ids)->mapWithKeys(fn ($id) => [$id => [
            'tasks' => (int) ($tasks[$id]->validated ?? 0),
            'overdue' => (int) ($tasks[$id]->overdue ?? 0),
            'blocked' => (int) ($tasks[$id]->blocked ?? 0),
            'trainings' => (int) ($trainings[$id]->validated ?? 0),
            'trainings_total' => (int) ($trainings[$id]->total ?? 0),
            'latest_score' => $scores[$id] ?? null,
        ]]);
    }
}
