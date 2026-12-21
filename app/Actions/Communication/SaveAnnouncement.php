<?php

namespace App\Actions\Communication;

use App\Enums\AnnouncementAudience;
use App\Enums\AnnouncementPriority;
use App\Models\Announcement;
use App\Models\Cohort;
use App\Models\Project;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Support\Markdown;
use App\Support\UserTime;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or edits an announcement. Dates are entered in the author's time zone. Publication
 * notifications (important and critical only) are sent by PublishDueAnnouncements, at once for an
 * immediate publication or when a scheduled one becomes due.
 */
class SaveAnnouncement
{
    public function __construct(protected AuditLogger $audit, protected PublishDueAnnouncements $publisher) {}

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $author, ?Announcement $announcement, array $input): Announcement
    {
        Gate::forUser($author)->authorize($announcement ? 'update' : 'create', $announcement ?? Announcement::class);

        $audience = AnnouncementAudience::tryFrom((string) ($input['audience'] ?? ''));
        $targetTable = match ($audience) {
            AnnouncementAudience::Cohorts => (new Cohort)->getTable(),
            AnnouncementAudience::Projects => (new Project)->getTable(),
            AnnouncementAudience::Users => (new User)->getTable(),
            default => null,
        };

        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:160'],
            'body' => ['required', 'string', 'max:10000'],
            'audience' => ['required', Rule::enum(AnnouncementAudience::class)],
            'priority' => ['required', Rule::enum(AnnouncementPriority::class)],
            'is_pinned' => ['boolean'],
            'requires_acknowledgement' => ['boolean'],
            'publish_at' => ['nullable', 'date'],
            'expires_at' => ['nullable', 'date'],
            'target_ids' => [$targetTable ? 'required' : 'nullable', 'array', 'max:200'],
            'target_ids.*' => $targetTable ? ['integer', Rule::exists($targetTable, 'id')] : ['prohibited'],
        ], [], [
            'title' => __('title'), 'body' => __('message'), 'publish_at' => __('publication date'),
            'expires_at' => __('expiration date'), 'target_ids' => __('recipients'),
        ])->validate();

        $publishAt = filled($data['publish_at'] ?? null) ? UserTime::parse($data['publish_at'], $author, 'publish_at') : ($announcement?->publish_at ?? now());
        $expiresAt = filled($data['expires_at'] ?? null) ? UserTime::parse($data['expires_at'], $author, 'expires_at') : null;

        if ($expiresAt && $expiresAt->lte($publishAt)) {
            throw ValidationException::withMessages(['expires_at' => __('The expiration must be after the publication date.')]);
        }

        $saved = DB::transaction(function () use ($author, $announcement, $data, $audience, $publishAt, $expiresAt) {
            $announcement ??= new Announcement(['author_id' => $author->id]);
            $wasNew = ! $announcement->exists;

            $announcement->fill([
                'title' => $data['title'], 'body' => $data['body'], 'html' => Markdown::toHtml($data['body']),
                'audience' => $audience, 'priority' => $data['priority'],
                'is_pinned' => (bool) ($data['is_pinned'] ?? false),
                'requires_acknowledgement' => (bool) ($data['requires_acknowledgement'] ?? false),
                'publish_at' => $publishAt, 'expires_at' => $expiresAt,
            ])->save();

            $announcement->targets()->delete();
            if ($type = $audience->targetType()) {
                foreach (array_unique(array_map('intval', $data['target_ids'] ?? [])) as $id) {
                    $announcement->targets()->create(['target_type' => $type, 'target_id' => $id]);
                }
            }

            $this->audit->record($wasNew ? 'announcement.created' : 'announcement.updated', $announcement, [
                'title' => $announcement->title, 'audience' => $audience->value, 'priority' => $announcement->priority->value,
                'publish_at' => $announcement->publish_at->toIso8601String(), 'expires_at' => $announcement->expires_at?->toIso8601String(),
                'targets' => count($data['target_ids'] ?? []),
            ], $author);

            return $announcement;
        });

        $this->publisher->handle();

        return $saved->fresh();
    }
}
