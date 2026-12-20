<?php

namespace App\Actions\Meetings;

use App\Enums\ActionItemStatus;
use App\Enums\MeetingStatus;
use App\Models\DevelopmentGoal;
use App\Models\Meeting;
use App\Models\MeetingActionItem;
use App\Models\Task;
use App\Models\User;
use App\Services\Notifications\MentorshipNotifications;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Follow-up action of a held meeting, assigned to one of its attendees and optionally linked to an
 * existing task or development goal. Assignees are notified once the report is published.
 */
class SaveActionItem
{
    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $actor, Meeting $meeting, array $input, ?MeetingActionItem $item = null): MeetingActionItem
    {
        if ($meeting->status !== MeetingStatus::Completed) {
            throw ValidationException::withMessages(['title' => __('Follow-up actions are added once the meeting has been held.')]);
        }

        $attendees = $meeting->attendeeIds();
        $data = Validator::make($input, [
            'title' => ['required', 'string', 'max:200'],
            'description' => ['nullable', 'string', 'max:2000'],
            'assignee_id' => ['required', 'integer', Rule::in($attendees)],
            'due_on' => ['nullable', 'date', $item ? 'nullable' : 'after_or_equal:today'],
            'task_id' => ['nullable', 'integer'],
            'development_goal_id' => ['nullable', 'integer'],
        ], ['assignee_id.in' => __('Choose a person who attended the meeting.')], ['assignee_id' => __('responsible person')])->validate();

        if (! empty($data['task_id'])) {
            $task = Task::with('project')->find($data['task_id']);
            if (! $task || ! $actor->can('view', $task)) {
                throw ValidationException::withMessages(['task_id' => __('Choose a task you can access.')]);
            }
        }
        if (! empty($data['development_goal_id']) && ! DevelopmentGoal::whereKey($data['development_goal_id'])->whereIn('mentee_id', $attendees)->exists()) {
            throw ValidationException::withMessages(['development_goal_id' => __('Choose a development goal of a participant.')]);
        }

        $values = [
            'title' => $data['title'], 'description' => ($data['description'] ?? null) ?: null, 'assignee_id' => (int) $data['assignee_id'],
            'due_on' => ($data['due_on'] ?? null) ?: null, 'task_id' => ($data['task_id'] ?? null) ?: null, 'development_goal_id' => ($data['development_goal_id'] ?? null) ?: null,
        ];

        $reassigned = $item === null || $item->assignee_id !== $values['assignee_id'];
        $item = $item ? tap($item)->update($values) : $meeting->actionItems()->create($values + ['created_by' => $actor->id, 'status' => ActionItemStatus::Pending]);

        if ($reassigned && $meeting->report()->first()?->isPublished()) {
            app(MentorshipNotifications::class)->actionItemAssigned($item, $actor);
        }

        return $item;
    }
}
