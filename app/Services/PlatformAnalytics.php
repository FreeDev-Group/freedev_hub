<?php

namespace App\Services;

use App\Enums\CohortStatus;
use App\Enums\CompetencyLevel;
use App\Enums\EvaluationStatus;
use App\Enums\ProjectRole;
use App\Enums\ProjectStatus;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\Mentorship;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\SkillAssessment;
use App\Models\Submission;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Platform-wide statistics for the administrator dashboard.
 * Progression figures use validated work and published evaluations only.
 */
class PlatformAnalytics
{
    public function __construct(protected MenteeProgress $progress) {}

    /**
     * @return array{mentees: int, unassigned: int, mentors: int, active_mentorships: int, pending_validations: int, pending_evaluations: int}
     */
    public function mentorship(): array
    {
        $mentees = User::active()->role(Role::Mentee->value);
        $assigned = Mentorship::active()->select('mentee_id');

        $pendingEvaluations = Project::where('status', ProjectStatus::Completed)
            ->whereNull('closed_at')
            ->join('project_members', 'project_members.project_id', '=', 'projects.id')
            ->where('project_members.role', ProjectRole::Member->value)
            ->whereNotExists(fn ($q) => $q->selectRaw(1)->from('project_evaluations')
                ->whereColumn('project_evaluations.project_id', 'projects.id')
                ->whereColumn('project_evaluations.mentee_id', 'project_members.user_id')
                ->where('project_evaluations.status', EvaluationStatus::Published->value))
            ->count();

        return [
            'mentees' => (clone $mentees)->count(),
            'unassigned' => (clone $mentees)->whereNotIn('id', $assigned)->count(),
            'mentors' => User::active()->role(Role::Mentor->value)->count(),
            'active_mentorships' => Mentorship::active()->count(),
            'pending_validations' => Submission::pending()->count(),
            'pending_evaluations' => $pendingEvaluations,
        ];
    }

    /**
     * @return Collection<int, array{cohort: Cohort, mentees: int, tasks: int, trainings: int, trainings_total: int, average_score: ?float}>
     */
    public function cohorts(): Collection
    {
        $cohorts = Cohort::whereIn('status', [CohortStatus::Planned, CohortStatus::Active])
            ->with('mentees:id,cohort_id')
            ->orderByDesc('starts_on')
            ->limit(8)
            ->get();

        $summaries = $this->progress->summaries($cohorts->flatMap->mentees->pluck('id'));
        $scores = ProjectEvaluation::published()->whereIn('mentee_id', $cohorts->flatMap->mentees->pluck('id'))->get(['mentee_id', 'final_score'])->groupBy('mentee_id');

        return $cohorts->map(function (Cohort $cohort) use ($summaries, $scores) {
            $ids = $cohort->mentees->pluck('id');
            $cohortScores = $ids->flatMap(fn ($id) => $scores->get($id, collect())->pluck('final_score'));

            return [
                'cohort' => $cohort,
                'mentees' => $ids->count(),
                'tasks' => $ids->sum(fn ($id) => $summaries[$id]['tasks']),
                'trainings' => $ids->sum(fn ($id) => $summaries[$id]['trainings']),
                'trainings_total' => $ids->sum(fn ($id) => $summaries[$id]['trainings_total']),
                'average_score' => $cohortScores->isEmpty() ? null : round($cohortScores->avg(fn ($s) => (float) $s), 1),
            ];
        });
    }

    /**
     * Projects per status.
     *
     * @return Collection<string, int>
     */
    public function projectStatuses(): Collection
    {
        $counts = Project::selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');

        return collect(ProjectStatus::cases())->mapWithKeys(fn ($s) => [$s->value => (int) $counts->get($s->value, 0)]);
    }

    /**
     * Current competency levels (latest assessment per mentee and skill), counted per level.
     *
     * @return array<string, mixed>
     */
    public function skillsChart(): array
    {
        $latest = SkillAssessment::selectRaw('max(id)')->groupBy('mentee_id', 'skill_id');
        $counts = SkillAssessment::whereIn('id', $latest)->selectRaw('level, count(*) as total')->groupBy('level')->pluck('total', 'level');

        return [
            'type' => 'bar',
            'labels' => array_map(fn ($l) => $l->value.' · '.$l->label(), CompetencyLevel::cases()),
            'datasets' => [['label' => __('Assessments'), 'data' => array_map(fn ($l) => (int) $counts->get($l->value, 0), CompetencyLevel::cases())]],
            'total' => (int) $counts->sum(),
        ];
    }

    /**
     * Average published score per month over the last 12 months.
     *
     * @return array<string, mixed>
     */
    public function performanceChart(): array
    {
        $months = collect(range(11, 0))->map(fn ($i) => now()->startOfMonth()->subMonths($i));
        $byMonth = ProjectEvaluation::published()
            ->where('published_at', '>=', $months->first())
            ->get(['published_at', 'final_score'])
            ->groupBy(fn ($e) => $e->published_at->format('Y-m'));

        return [
            'type' => 'line',
            'labels' => $months->map(fn ($m) => $m->isoFormat('MMM YY'))->all(),
            'datasets' => [['label' => __('Average score'), 'data' => $months->map(fn ($m) => ($rows = $byMonth->get($m->format('Y-m'))) ? round($rows->avg(fn ($e) => (float) $e->final_score), 1) : null)->all()]],
            'max' => 100,
            'total' => $byMonth->flatten()->count(),
        ];
    }
}
