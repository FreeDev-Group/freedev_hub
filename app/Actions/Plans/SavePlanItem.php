<?php

namespace App\Actions\Plans;

use App\Enums\CompetencyLevel;
use App\Enums\PlanItemType;
use App\Models\DevelopmentGoal;
use App\Models\DevelopmentPlan;
use App\Models\DevelopmentPlanItem;
use App\Models\LearningPath;
use App\Models\Project;
use App\Models\Skill;
use App\Models\Task;
use App\Models\Training;
use App\Models\User;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Links an existing record to a plan (never a copy): the mentee's own goals and tasks, catalog
 * skills (with a target level), training, learning paths and projects the mentee belongs to.
 */
class SavePlanItem
{
    /**
     * @param  array{item_type?: string, item_id?: mixed, target_level?: mixed, target_on?: ?string, note?: ?string}  $input
     */
    public function handle(User $actor, DevelopmentPlan $plan, array $input, ?DevelopmentPlanItem $item = null): DevelopmentPlanItem
    {
        if (! $plan->status->isEditable()) {
            throw ValidationException::withMessages(['item_id' => __('Completed and archived plans cannot be changed.')]);
        }

        $data = Validator::make($input, [
            'item_type' => ['required', Rule::enum(PlanItemType::class)],
            'item_id' => ['required', 'integer'],
            'target_level' => ['nullable', 'integer', Rule::enum(CompetencyLevel::class), Rule::requiredIf(($input['item_type'] ?? null) === PlanItemType::Skill->value)],
            'target_on' => ['nullable', 'date'],
            'note' => ['nullable', 'string', 'max:500'],
        ], attributes: ['item_id' => __('item'), 'target_level' => __('target level')])->validate();

        $type = PlanItemType::from($data['item_type']);
        $id = (int) $data['item_id'];
        $menteeId = $plan->mentee_id;

        $valid = match ($type) {
            PlanItemType::Goal => DevelopmentGoal::whereKey($id)->where('mentee_id', $menteeId)->exists(),
            PlanItemType::Skill => Skill::whereKey($id)->whereNull('archived_at')->exists(),
            PlanItemType::Training => Training::whereKey($id)->whereNull('archived_at')->exists(),
            PlanItemType::LearningPath => LearningPath::whereKey($id)->exists(),
            PlanItemType::Task => Task::whereKey($id)->whereHas('assignees', fn ($q) => $q->whereKey($menteeId))->exists(),
            PlanItemType::Project => Project::whereKey($id)->whereHas('members', fn ($q) => $q->whereKey($menteeId))->exists(),
        };

        if (! $valid) {
            throw ValidationException::withMessages(['item_id' => match ($type) {
                PlanItemType::Goal => __('Choose one of the mentee’s development goals.'),
                PlanItemType::Task => __('Choose a task assigned to the mentee.'),
                PlanItemType::Project => __('Choose a project the mentee belongs to.'),
                default => __('Choose an available item.'),
            }]);
        }

        $duplicate = $plan->items()->where('item_type', $type)->where('item_id', $id)->when($item, fn ($q) => $q->whereKeyNot($item->id))->exists();
        if ($duplicate) {
            throw ValidationException::withMessages(['item_id' => __('This item is already part of the plan.')]);
        }

        $values = [
            'item_type' => $type,
            'item_id' => $id,
            'target_level' => $type === PlanItemType::Skill ? (int) $data['target_level'] : null,
            'target_on' => ($data['target_on'] ?? null) ?: null,
            'note' => ($data['note'] ?? null) ?: null,
        ];

        if ($item) {
            $item->update($values);

            return $item;
        }

        return $plan->items()->create($values + ['position' => (int) $plan->items()->max('position') + 1]);
    }
}
