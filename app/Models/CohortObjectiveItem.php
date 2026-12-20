<?php

namespace App\Models;

use App\Enums\CompetencyLevel;
use App\Enums\PlanItemType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['cohort_objective_id', 'item_type', 'item_id', 'target_level'])]
class CohortObjectiveItem extends Model
{
    protected function casts(): array
    {
        return ['item_type' => PlanItemType::class, 'target_level' => CompetencyLevel::class];
    }
}
