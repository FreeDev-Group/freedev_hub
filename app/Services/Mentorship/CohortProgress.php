<?php

namespace App\Services\Mentorship;

use App\Enums\ObjectiveStatus;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\CohortObjective;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * Collective progress of cohort objectives: for every item, the share of the cohort's active mentees
 * who completed it (AchievementEvaluator rules); an objective's progress is the mean over its items.
 */
class CohortProgress
{
    public function __construct(protected AchievementEvaluator $evaluator) {}

    /**
     * @param  Collection<int, CohortObjective>  $objectives  with `items` loaded
     * @return Collection<int, array{percent: ?int, mentees: int, items: array<int, array{done: int, percent: ?int}>}>
     */
    public function forObjectives(Collection $objectives): Collection
    {
        $menteesByCohort = User::role(Role::Mentee->value)->active()
            ->whereIn('cohort_id', $objectives->pluck('cohort_id')->unique())
            ->get(['id', 'cohort_id'])->groupBy('cohort_id')->map->pluck('id');

        return $objectives->mapWithKeys(function (CohortObjective $objective) use ($menteesByCohort) {
            $mentees = $menteesByCohort->get($objective->cohort_id, collect());
            $matrix = $this->evaluator->evaluate($objective->items, $mentees);
            $items = $objective->items->mapWithKeys(function ($item) use ($matrix, $mentees) {
                $done = collect($matrix[$item->item_type->value.':'.$item->item_id] ?? [])->filter()->count();

                return [$item->id => ['done' => $done, 'percent' => $mentees->isEmpty() ? null : (int) round($done * 100 / $mentees->count())]];
            });
            $percents = $items->pluck('percent')->filter(fn ($p) => $p !== null);

            return [$objective->id => [
                'percent' => $percents->isEmpty() ? null : (int) round($percents->avg()),
                'mentees' => $mentees->count(),
                'items' => $items->all(),
            ]];
        });
    }

    /**
     * Cohort comparison: objectives, achieved and average progress of active objectives.
     *
     * @param  Collection<int, int>|null  $cohortIds  null for every cohort with objectives
     * @return Collection<int, array{cohort: Cohort, objectives: int, achieved: int, overdue: int, percent: ?int, mentees: int}>
     */
    public function comparison(?Collection $cohortIds = null): Collection
    {
        $objectives = CohortObjective::with(['items', 'cohort'])
            ->when($cohortIds !== null, fn ($q) => $q->whereIn('cohort_id', $cohortIds))
            ->where('status', '!=', ObjectiveStatus::Cancelled)
            ->get();
        $progress = $this->forObjectives($objectives->where('status', ObjectiveStatus::Active));

        return $objectives->groupBy('cohort_id')->map(function (Collection $group) use ($progress) {
            $active = $group->where('status', ObjectiveStatus::Active);
            $percents = $active->map(fn ($o) => $progress[$o->id]['percent'] ?? null)->filter(fn ($p) => $p !== null);

            return [
                'cohort' => $group->first()->cohort,
                'objectives' => $group->count(),
                'achieved' => $group->where('status', ObjectiveStatus::Achieved)->count(),
                'overdue' => $active->filter->isOverdue()->count(),
                'percent' => $percents->isEmpty() ? null : (int) round($percents->avg()),
                'mentees' => $active->isEmpty() ? 0 : ($progress[$active->first()->id]['mentees'] ?? 0),
            ];
        })->sortBy(fn ($row) => $row['cohort']->name)->values();
    }
}
