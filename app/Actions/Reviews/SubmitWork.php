<?php

namespace App\Actions\Reviews;

use App\Enums\SubmissionStatus;
use App\Enums\WorkStatus;
use App\Models\Contracts\Reviewable;
use App\Models\Submission;
use App\Models\User;
use App\Services\Notifier;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * In progress -> Pending review, with evidence (links and/or files).
 */
class SubmitWork
{
    public const MAX_FILES = 5;

    public const MAX_KB = 10240;

    public const MIMES = 'pdf,png,jpg,jpeg,gif,webp,txt,md,csv,zip,docx,xlsx,pptx';

    /**
     * @param  Model&Reviewable  $work
     * @param  list<string>  $links
     * @param  list<UploadedFile>  $files
     */
    public function handle(User $submitter, Reviewable $work, ?string $note, array $links = [], array $files = []): Submission
    {
        $links = array_values(array_filter(array_map('trim', $links), fn ($l) => $l !== ''));

        Validator::make(['note' => $note, 'links' => $links, 'files' => $files], [
            'note' => ['nullable', 'string', 'max:5000'],
            'links' => ['array', 'max:10'],
            'links.*' => ['url:http,https', 'max:2048'],
            'files' => ['array', 'max:'.self::MAX_FILES],
            'files.*' => ['file', 'max:'.self::MAX_KB, 'mimes:'.self::MIMES],
        ], attributes: ['links.*' => __('link'), 'files.*' => __('file')])->validate();

        if ($links === [] && $files === []) {
            throw ValidationException::withMessages(['evidence' => __('Add at least one link or file as evidence.')]);
        }

        if (! $work->canBeSubmittedBy($submitter)) {
            throw ValidationException::withMessages(['evidence' => __('Only assigned mentees can submit this work.')]);
        }

        $stored = [];

        try {
            return DB::transaction(function () use ($submitter, $work, $note, $links, $files, &$stored) {
                $locked = $work->newQuery()->whereKey($work->getKey())->lockForUpdate()->first();

                if ($locked->status !== WorkStatus::InProgress) {
                    throw ValidationException::withMessages(['evidence' => __('Only work in progress can be submitted for review.')]);
                }

                $submission = $locked->submissions()->create([
                    'submitted_by' => $submitter->id,
                    'note' => $note ?: null,
                    'status' => SubmissionStatus::Pending,
                    'submitted_at' => now(),
                ]);

                foreach ($links as $url) {
                    $submission->evidences()->create(['type' => 'link', 'url' => $url]);
                }

                foreach ($files as $file) {
                    $path = $file->store("submissions/{$submission->id}", 'local');
                    $stored[] = $path;
                    $submission->evidences()->create([
                        'type' => 'file', 'disk' => 'local', 'path' => $path,
                        'original_name' => mb_substr($file->getClientOriginalName(), 0, 255),
                        'mime_type' => $file->getMimeType(), 'size' => $file->getSize(),
                    ]);
                }

                $locked->forceFill(['status' => WorkStatus::PendingReview])->save();
                $work->setRawAttributes($locked->getAttributes(), true);

                app(Notifier::class)->workSubmitted($submission, $work, $submitter);

                return $submission;
            });
        } catch (\Throwable $e) {
            Storage::disk('local')->delete($stored);

            throw $e;
        }
    }
}
