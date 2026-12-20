<?php

namespace App\Actions\CohortObjectives;

use App\Enums\CompetencyLevel;
use App\Enums\ObjectiveStatus;
use App\Enums\PlanItemType;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\CohortObjective;
use App\Models\LearningPath;
use App\Models\Project;
use App\Models\Skill;
use App\Models\Training;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Administrators define cohort objectives that reference existing skills (with a target level),
 * training, learning paths and projects, and name the responsible mentors (who are notified).
 */
class SaveCohortObjective
{
    /**
     * @param  array<string, mixed>  $input  items: list of {item_type, item_id, target_level}
     */
    public function handle(User $actor, ?CohortObjective $objective, array $input): CohortObjective
    {
        if ($objective && $objective->status !== ObjectiveStatus::Active) {
            throw ValidationException::withMessages(['title' => __('Only active objectives can be changed.')]);
        }

        $data = Validator::make($input, [
            'cohort_id' => ['required', 'integer', Rule::exists(Cohort::class, 'id')],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'expected_achievements' => ['nullable', 'string', 'max:5000'],
            'due_on' => ['nullable', 'date'],
            'mentor_ids' => ['array', 'max:20'],
            'mentor_ids.*' => ['integer', 'distinct'],
            'items' => ['required', 'array', 'min:1', 'max:30'],
            'items.*.item_type' => ['required', Rule::in(array_map(fn ($t) => $t->value, PlanItemType::forCohorts()))],
            'items.*.item_id' => ['required', 'integer'],
            'items.*.target_level' => ['nullable', 'integer', Rule::enum(CompetencyLevel::class)],
        ], attributes: ['cohort_id' => __('cohort'), 'items' => __('targets'), 'mentor_ids' => __('responsible mentors')])->validate();

        $mentors = User::active()->role(Role::Mentor->value)->whereIn('id', $data['mentor_ids'] ?? [])->get();
        if ($mentors->count() !== count($data['mentor_ids'] ?? [])) {
            throw ValidationException::withMessages(['mentor_ids' => __('Choose active mentors.')]);
        }

        $items = collect($data['items'])->map(fn ($i) => ['item_type' => $i['item_type'], 'item_id' => (int) $i['item_id'],
            'target_level' => $i['item_type'] === PlanItemType::Skill->value ? (int) ($i['target_level'] ?? CompetencyLevel::Autonomous->value) : null])
            ->unique(fn ($i) => $i['item_type'].':'.$i['item_id'])->values();
        $this->validateItems($items);

        [$objective, $added] = DB::transaction(function () use ($actor, $objective, $data, $mentors, $items) {
            $values = [
                'cohort_id' => $data['cohort_id'], 'title' => $data['title'],
                'description' => ($data['description'] ?? null) ?: null,
                'expected_achievements' => ($data['expected_achievements'] ?? null) ?: null,
                'due_on' => ($data['due_on'] ?? null) ?: null,
            ];
            $creating = $objective === null;
            $objective = $creating
                ? CohortObjective::create($values + ['created_by' => $actor->id, 'status' => ObjectiveStatus::Active])
                : tap($objective)->update($values);

            $objective->items()->delete();
            $objective->items()->createMany($items->all());
            $before = $creating ? collect() : $objective->mentors()->pluck('users.id');
            $objective->mentors()->sync($mentors->pluck('id'));

            app(AuditLogger::class)->record($creating ? 'cohort_objective.created' : 'cohort_objective.updated', $objective, ['cohort_id' => $objective->cohort_id], $actor);

            return [$objective, $mentors->whereNotIn('id', $before)->values()];
        });

        if ($added->isNotEmpty()) {
            app(MentorshipNotifications::class)->cohortObjectiveAssigned($objective, $added, $actor);
        }

        return $objective;
    }

    protected function validateItems($items): void
    {
        foreach ($items->groupBy('item_type') as $type => $group) {
            $ids = $group->pluck('item_id');
            $found = match (PlanItemType::from($type)) {
                PlanItemType::Skill => Skill::whereIn('id', $ids)->whereNull('archived_at')->count(),
                PlanItemType::Training => Training::whereIn('id', $ids)->whereNull('archived_at')->count(),
                PlanItemType::LearningPath => LearningPath::whereIn('id', $ids)->count(),
                PlanItemType::Project => Project::whereIn('id', $ids)->count(),
                default => 0,
            };
            if ($found !== $ids->count()) {
                throw ValidationException::withMessages(['items' => __('Choose available skills, training, learning paths or projects.')]);
            }
        }
    }
}
