<?php

namespace App\Models;

use App\Enums\CompetencyLevel;
use App\Enums\PlanItemType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Reference to an existing record (see PlanItemType); the record is resolved by AchievementEvaluator.
 */
#[Fillable(['development_plan_id', 'item_type', 'item_id', 'target_level', 'target_on', 'note', 'position'])]
class DevelopmentPlanItem extends Model
{
    protected function casts(): array
    {
        return [
            'item_type' => PlanItemType::class,
            'target_level' => CompetencyLevel::class,
            'target_on' => 'date',
        ];
    }

    /** @return BelongsTo<DevelopmentPlan, $this> */
    public function plan(): BelongsTo
    {
        return $this->belongsTo(DevelopmentPlan::class, 'development_plan_id');
    }
}
