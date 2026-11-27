<?php

namespace App\Models\Concerns;

use App\Models\Submission;
use Illuminate\Database\Eloquent\Relations\MorphMany;
use Illuminate\Database\Eloquent\Relations\MorphOne;

trait HasSubmissions
{
    /** @return MorphMany<Submission, $this> */
    public function submissions(): MorphMany
    {
        return $this->morphMany(Submission::class, 'submittable')->latest('submitted_at')->latest('id');
    }

    /** @return MorphOne<Submission, $this> */
    public function latestSubmission(): MorphOne
    {
        return $this->morphOne(Submission::class, 'submittable')->latestOfMany(['submitted_at', 'id']);
    }
}
