<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Stored on the private disk and served only through MeetingAttachmentController. */
#[Fillable(['meeting_report_id', 'user_id', 'disk', 'path', 'original_name', 'mime_type', 'size'])]
class MeetingAttachment extends Model
{
    /** @return BelongsTo<MeetingReport, $this> */
    public function report(): BelongsTo
    {
        return $this->belongsTo(MeetingReport::class, 'meeting_report_id');
    }
}
