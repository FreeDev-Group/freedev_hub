<?php

namespace App\Actions\Meetings;

use App\Actions\Projects\AddTaskAttachment;
use App\Models\MeetingAttachment;
use App\Models\MeetingReport;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/** Same storage rules as task attachments: private disk, size and type whitelist, authorized download. */
class AddMeetingAttachment
{
    public const MAX_FILES = 10;

    public function handle(User $uploader, MeetingReport $report, mixed $file): MeetingAttachment
    {
        if ($report->isPublished()) {
            throw ValidationException::withMessages(['upload' => __('Published reports cannot be changed.')]);
        }

        Validator::make(['upload' => $file], [
            'upload' => ['required', 'file', 'max:'.AddTaskAttachment::MAX_KB, 'mimes:'.AddTaskAttachment::MIMES],
        ], attributes: ['upload' => __('file')])->validate();

        if ($report->attachments()->count() >= self::MAX_FILES) {
            throw ValidationException::withMessages(['upload' => __('A report can have at most :count attachments.', ['count' => self::MAX_FILES])]);
        }

        /** @var UploadedFile $file */
        $path = $file->store("meeting-reports/{$report->id}", 'local');

        return $report->attachments()->create([
            'user_id' => $uploader->id, 'disk' => 'local', 'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType(), 'size' => $file->getSize(),
        ]);
    }
}
