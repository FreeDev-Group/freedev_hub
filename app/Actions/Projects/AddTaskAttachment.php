<?php

namespace App\Actions\Projects;

use App\Models\Task;
use App\Models\TaskAttachment;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Validator;

/**
 * Stores files on the private disk; they are served only through an authorized route.
 */
class AddTaskAttachment
{
    public const MAX_KB = 10240;

    public const MIMES = 'pdf,png,jpg,jpeg,gif,webp,txt,md,csv,zip,docx,xlsx,pptx';

    public function handle(User $uploader, Task $task, mixed $file): TaskAttachment
    {
        Validator::make(['file' => $file], [
            'file' => ['required', 'file', 'max:'.self::MAX_KB, 'mimes:'.self::MIMES],
        ])->validate();

        /** @var UploadedFile $file */
        $path = $file->store("task-attachments/{$task->id}", 'local');

        return $task->attachments()->create([
            'user_id' => $uploader->id,
            'disk' => 'local',
            'path' => $path,
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
            'mime_type' => $file->getMimeType(),
            'size' => $file->getSize(),
        ]);
    }
}
