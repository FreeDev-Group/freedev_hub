<?php

namespace App\Services\Mentorship;

use App\Enums\CompetencyLevel;
use App\Enums\GoalStatus;
use App\Enums\PlanItemType;
use App\Enums\WorkStatus;
use App\Models\DevelopmentGoal;
use App\Models\LearningPath;
use App\Models\Project;
use App\Models\ProjectEvaluation;
use App\Models\Skill;
use App\Models\SkillAssessment;
use App\Models\Task;
use App\Models\Training;
use App\Models\TrainingAssignment;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Official completion of plan and objective items, from validated records only: achieved goals,
 * mentor-validated tasks and training, the latest explicit competency assessment and published
 * project evaluations. Drafts, pending submissions and GitHub activity never count.
 *
 * Every lookup is batched per item type (no per-item queries).
 */
class AchievementEvaluator
{
    /**
     * @param  iterable<object{item_type: PlanItemType, item_id: int, target_level: ?CompetencyLevel}>  $items
     * @param  Collection<int, int>|array<int, int>  $menteeIds
     * @return array<string, array<int, bool>> "type:id" => [mentee id => done]
     */
    public function evaluate(iterable $items, Collection|array $menteeIds): array
    {
        $menteeIds = collect($menteeIds)->unique()->values();
        $byType = collect($items)->groupBy(fn ($i) => $i->item_type->value);
        $result = [];

        foreach ($byType as $type => $group) {
            $ids = $group->pluck('item_id')->unique()->values();
            $done = $menteeIds->isEmpty() ? [] : match (PlanItemType::from($type)) {
                PlanItemType::Goal => $this->goals($ids),
                PlanItemType::Training => $this->trainings($ids, $menteeIds),
                PlanItemType::LearningPath => $this->paths($ids, $menteeIds),
                PlanItemType::Task => $this->tasks($ids, $menteeIds),
                PlanItemType::Project => $this->projects($ids, $menteeIds),
                PlanItemType::Skill => $this->skills($group, $menteeIds),
            };

            foreach ($group as $item) {
                $key = $type.':'.$item->item_id;
                foreach ($menteeIds as $menteeId) {
                    $result[$key][$menteeId] = isset($done[$item->item_id.':'.$menteeId]);
                }
            }
        }

        return $result;
    }

    /**
     * Completed share (0–100) for one mentee, or null when there is nothing to measure.
     *
     * @param  iterable<object>  $items
     * @return array{done: int, total: int, percent: ?int, items: array<string, bool>}
     */
    public function progress(iterable $items, int $menteeId): array
    {
        $flat = collect($this->evaluate($items, [$menteeId]))->map(fn ($m) => $m[$menteeId] ?? false);
        $total = $flat->count();
        $done = $flat->filter()->count();

        return ['done' => $done, 'total' => $total, 'percent' => $total ? (int) round($done * 100 / $total) : null, 'items' => $flat->all()];
    }

    /**
     * Titles and links of the referenced records, for display.
     *
     * @param  iterable<object>  $items
     * @return array<string, array{title: string, subtitle: ?string, url: ?string, archived: bool}>
     */
    public function describe(iterable $items): array
    {
        $out = [];

        foreach (collect($items)->groupBy(fn ($i) => $i->item_type->value) as $type => $group) {
            $ids = $group->pluck('item_id')->unique();
            $models = (match (PlanItemType::from($type)) {
                PlanItemType::Goal => DevelopmentGoal::whereIn('id', $ids)->get(),
                PlanItemType::Skill => Skill::with('category:id,name')->whereIn('id', $ids)->get(),
                PlanItemType::Training => Training::whereIn('id', $ids)->get(),
                PlanItemType::LearningPath => LearningPath::withCount('trainings')->whereIn('id', $ids)->get(),
                PlanItemType::Task => Task::with('project:id,name')->whereIn('id', $ids)->get(),
                PlanItemType::Project => Project::whereIn('id', $ids)->get(),
            })->keyBy('id');

            foreach ($ids as $id) {
                $m = $models->get($id);
                $out[$type.':'.$id] = match (true) {
                    $m === null => ['title' => __('Deleted record'), 'subtitle' => null, 'url' => null, 'archived' => true],
                    $m instanceof DevelopmentGoal => ['title' => $m->title, 'subtitle' => $m->status->label(), 'url' => null, 'archived' => false],
                    $m instanceof Skill => ['title' => $m->name, 'subtitle' => $m->category?->name, 'url' => null, 'archived' => $m->isArchived()],
                    $m instanceof Training => ['title' => $m->title, 'subtitle' => $m->type?->label(), 'url' => route('trainings.index', ['search' => $m->title]), 'archived' => $m->isArchived()],
                    $m instanceof LearningPath => ['title' => $m->name, 'subtitle' => trans_choice(':count training|:count trainings', $m->trainings_count), 'url' => null, 'archived' => false],
                    $m instanceof Task => ['title' => $m->title, 'subtitle' => $m->project?->name, 'url' => route('projects.show', ['project' => $m->project_id, 'task' => $m->id]), 'archived' => false],
                    $m instanceof Project => ['title' => $m->name, 'subtitle' => $m->status->label(), 'url' => route('projects.show', $m), 'archived' => false],
                };
            }
        }

        return $out;
    }

    /** @return array<string, true> */
    protected function goals(Collection $ids): array
    {
        return DevelopmentGoal::whereIn('id', $ids)->where('status', GoalStatus::Achieved)->get(['id', 'mentee_id'])
            ->mapWithKeys(fn ($g) => [$g->id.':'.$g->mentee_id => true])->all();
    }

    /** @return array<string, true> */
    protected function trainings(Collection $ids, Collection $menteeIds): array
    {
        return TrainingAssignment::whereIn('training_id', $ids)->whereIn('mentee_id', $menteeIds)->where('status', WorkStatus::Validated)
            ->get(['training_id', 'mentee_id'])->mapWithKeys(fn ($a) => [$a->training_id.':'.$a->mentee_id => true])->all();
    }

    /** @return array<string, true> */
    protected function paths(Collection $ids, Collection $menteeIds): array
    {
        $pathTrainings = DB::table('learning_path_trainings')->whereIn('learning_path_id', $ids)->get(['learning_path_id', 'training_id'])->groupBy('learning_path_id');
        $validated = TrainingAssignment::whereIn('training_id', $pathTrainings->flatten()->pluck('training_id')->unique())
            ->whereIn('mentee_id', $menteeIds)->where('status', WorkStatus::Validated)->get(['training_id', 'mentee_id'])
            ->groupBy('mentee_id')->map(fn ($rows) => $rows->pluck('training_id')->flip());
        $done = [];

        foreach ($pathTrainings as $pathId => $rows) {
            foreach ($menteeIds as $menteeId) {
                $mine = $validated->get($menteeId, collect());
                if ($rows->isNotEmpty() && $rows->every(fn ($r) => $mine->has($r->training_id))) {
                    $done[$pathId.':'.$menteeId] = true;
                }
            }
        }

        return $done;
    }

    /** @return array<string, true> */
    protected function tasks(Collection $ids, Collection $menteeIds): array
    {
        return DB::table('task_assignments')->join('tasks', 'tasks.id', '=', 'task_assignments.task_id')
            ->whereIn('task_assignments.task_id', $ids)->whereIn('task_assignments.user_id', $menteeIds)
            ->where('tasks.status', WorkStatus::Validated->value)
            ->get(['task_assignments.task_id', 'task_assignments.user_id'])
            ->mapWithKeys(fn ($r) => [$r->task_id.':'.$r->user_id => true])->all();
    }

    /** @return array<string, true> */
    protected function projects(Collection $ids, Collection $menteeIds): array
    {
        return ProjectEvaluation::published()->whereIn('project_id', $ids)->whereIn('mentee_id', $menteeIds)->get(['project_id', 'mentee_id'])
            ->mapWithKeys(fn ($e) => [$e->project_id.':'.$e->mentee_id => true])->all();
    }

    /** Latest explicit assessment per mentee and skill (append-only history, ADR-012). @return array<string, true> */
    protected function skills(Collection $items, Collection $menteeIds): array
    {
        $latest = SkillAssessment::whereIn('id', SkillAssessment::selectRaw('max(id)')
            ->whereIn('skill_id', $items->pluck('item_id')->unique())->whereIn('mentee_id', $menteeIds)
            ->groupBy('mentee_id', 'skill_id'))->get(['skill_id', 'mentee_id', 'level']);
        $targets = $items->mapWithKeys(fn ($i) => [$i->item_id => $i->target_level?->value ?? 3]);

        return $latest->filter(fn ($a) => $a->level->value >= ($targets[$a->skill_id] ?? 3))
            ->mapWithKeys(fn ($a) => [$a->skill_id.':'.$a->mentee_id => true])->all();
    }
}
