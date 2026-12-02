<?php

namespace App\Enums;

/**
 * Workflow events users can be notified about. In-app delivery is on by
 * default; e-mail is opt-in per type (Settings → Notifications).
 */
enum NotificationType: string
{
    case TaskAssigned = 'task_assigned';
    case TrainingAssigned = 'training_assigned';
    case WorkSubmitted = 'work_submitted';
    case SubmissionReviewed = 'submission_reviewed';
    case EvaluationPublished = 'evaluation_published';
    case DeadlineReminder = 'deadline_reminder';

    public function label(): string
    {
        return match ($this) {
            self::TaskAssigned => __('Task assignments'),
            self::TrainingAssigned => __('Training assignments'),
            self::WorkSubmitted => __('Work submitted for review'),
            self::SubmissionReviewed => __('Review decisions'),
            self::EvaluationPublished => __('Published evaluations'),
            self::DeadlineReminder => __('Deadline reminders'),
        };
    }

    /** Singular label shown above the email heading. */
    public function emailLabel(): string
    {
        return match ($this) {
            self::TaskAssigned => __('Task assignment'),
            self::TrainingAssigned => __('Training assignment'),
            self::WorkSubmitted => __('Review request'),
            self::SubmissionReviewed => __('Review decision'),
            self::EvaluationPublished => __('Project evaluation'),
            self::DeadlineReminder => __('Deadline reminder'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::TaskAssigned => __('When you are assigned to a project task.'),
            self::TrainingAssigned => __('When a mentor assigns you training.'),
            self::WorkSubmitted => __('When a mentee submits work you can review.'),
            self::SubmissionReviewed => __('When your submitted work is validated or needs changes.'),
            self::EvaluationPublished => __('When a project evaluation about you is published.'),
            self::DeadlineReminder => __('The day before an assigned task or training is due.'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::TaskAssigned => 'folder',
            self::TrainingAssigned => 'academic-cap',
            self::WorkSubmitted => 'inbox-arrow-down',
            self::SubmissionReviewed => 'check-badge',
            self::EvaluationPublished => 'clipboard-document-check',
            self::DeadlineReminder => 'clock',
        };
    }

    /**
     * Types relevant to a role, shown in notification preferences.
     *
     * @return list<self>
     */
    public static function forRole(?Role $role): array
    {
        return match ($role) {
            Role::Mentor => [self::WorkSubmitted],
            Role::Mentee => [self::TaskAssigned, self::TrainingAssigned, self::SubmissionReviewed, self::EvaluationPublished, self::DeadlineReminder],
            default => [],
        };
    }
}
