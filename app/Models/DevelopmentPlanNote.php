<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Mentee feedback or mentor recommendation on a plan (append-only).
 */
#[Fillable(['development_plan_id', 'author_id', 'kind', 'body'])]
class DevelopmentPlanNote extends Model
{
    public const FEEDBACK = 'feedback';

    public const RECOMMENDATION = 'recommendation';

    /** @return BelongsTo<User, $this> */
    public function author(): BelongsTo
    {
        return $this->belongsTo(User::class, 'author_id');
    }
}
