<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[Fillable(['submission_id', 'type', 'url', 'disk', 'path', 'original_name', 'mime_type', 'size'])]
#[Hidden(['disk', 'path'])]
class SubmissionEvidence extends Model
{
    protected $table = 'submission_evidences';

    /** @return BelongsTo<Submission, $this> */
    public function submission(): BelongsTo
    {
        return $this->belongsTo(Submission::class);
    }

    public function isFile(): bool
    {
        return $this->type === 'file';
    }

    public function label(): string
    {
        return $this->isFile() ? (string) $this->original_name : (string) $this->url;
    }
}
