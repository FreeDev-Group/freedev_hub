<?php

namespace App\Services\Communication;

use App\Models\DevelopmentPlan;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\Message;
use App\Models\Task;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Validation\ValidationException;

/**
 * Platform records a message may reference: a task, a meeting (and its published report), a
 * follow-up action item or a development plan. A reference is a link only: discussing a task never
 * changes its status, validates it or assesses a competency. Each reader sees the reference only if
 * they may view the record themselves.
 */
class MessageSubjects
{
    /** @var array<string, class-string<Model>> */
    public const TYPES = [
        'task' => Task::class,
        'meeting' => Meeting::class,
        'action_item' => MeetingActionItem::class,
        'plan' => DevelopmentPlan::class,
    ];

    /**
     * Resolves "type:id" for the sender, who must be allowed to view the record.
     */
    public function resolve(User $sender, ?string $reference): ?Model
    {
        if ($reference === null || $reference === '') {
            return null;
        }

        [$type, $id] = array_pad(explode(':', $reference, 2), 2, null);
        $class = self::TYPES[$type] ?? null;
        $model = $class && ctype_digit((string) $id) ? $class::find((int) $id) : null;

        if ($model === null || ! $this->canView($sender, $model)) {
            throw ValidationException::withMessages(['reference' => __('This record cannot be shared.')]);
        }

        return $model;
    }

    public function canView(User $user, Model $subject): bool
    {
        return match (true) {
            $subject instanceof MeetingActionItem => $user->can('view', $subject->loadMissing('meeting')->meeting)
                && ($subject->assignee_id === $user->id || $subject->meeting->organizer_id === $user->id || $user->can('viewReport', $subject->meeting)),
            $subject instanceof Task => $user->can('view', $subject->loadMissing('project')),
            default => $user->can('view', $subject),
        };
    }

    /**
     * Chip data for a reader, or null when they may not see the record.
     *
     * @return array{type: string, icon: string, label: string, title: string, url: string}|null
     */
    public function present(User $viewer, Message $message): ?array
    {
        $subject = $message->subject;

        if ($subject === null || ! $this->canView($viewer, $subject)) {
            return null;
        }

        return match (true) {
            $subject instanceof Task => ['type' => 'task', 'icon' => 'clipboard-document-list', 'label' => __('Task'), 'title' => $subject->title,
                'url' => route('projects.show', ['project' => $subject->project_id, 'task' => $subject->id])],
            $subject instanceof Meeting => ['type' => 'meeting', 'icon' => 'calendar-days',
                'label' => $viewer->can('viewReport', $subject->loadMissing('report')) && $subject->report?->isPublished() ? __('Meeting and report') : __('Meeting'),
                'title' => $subject->title, 'url' => route('meetings.show', $subject)],
            $subject instanceof MeetingActionItem => ['type' => 'action_item', 'icon' => 'check-circle', 'label' => __('Follow-up action'), 'title' => $subject->title,
                'url' => route('meetings.show', $subject->meeting_id)],
            $subject instanceof DevelopmentPlan => ['type' => 'plan', 'icon' => 'map', 'label' => __('Development plan'), 'title' => $subject->title,
                'url' => route('plans.show', $subject)],
            default => null,
        };
    }

    public static function keyFor(Model $subject): ?string
    {
        $type = array_search($subject::class, self::TYPES, true);

        return $type === false ? null : $type.':'.$subject->getKey();
    }
}
