<?php

namespace App\Enums;

/**
 * Workflow events users can be notified about. In-app delivery is on by
 * default; e-mail is opt-in per type (Settings → Notifications). Account
 * invitations, activation and security e-mails are not workflow notifications
 * and are always sent.
 */
enum NotificationType: string
{
    // Account and mentorship.
    case MenteeCreated = 'mentee_created';
    case InvitationDelivery = 'invitation_delivery';
    case AccountActivated = 'account_activated';
    case MentorAssigned = 'mentor_assigned';
    case MentorshipEnded = 'mentorship_ended';

    // Projects and tasks.
    case ProjectCreated = 'project_created';
    case ProjectMembership = 'project_membership';
    case TaskAssigned = 'task_assigned';
    case TaskBlocker = 'task_blocker';
    case TaskComment = 'task_comment';
    case MilestoneCompleted = 'milestone_completed';
    case ProjectClosed = 'project_closed';

    // Training and learning.
    case TrainingAssigned = 'training_assigned';
    case WeeklyReportSubmitted = 'weekly_report_submitted';
    case WeeklyReportReviewed = 'weekly_report_reviewed';
    case DevelopmentGoal = 'development_goal';

    // Reviews and evaluations.
    case WorkSubmitted = 'work_submitted';
    case SubmissionReviewed = 'submission_reviewed';
    case CompetencyAssessed = 'competency_assessed';
    case EvaluationPublished = 'evaluation_published';

    // Mentoring and follow-up (Phase 11).
    case OnboardingProgress = 'onboarding_progress';
    case OnboardingCompleted = 'onboarding_completed';
    case OnboardingReminder = 'onboarding_reminder';
    case InitialAssessmentPublished = 'initial_assessment_published';
    case DevelopmentPlan = 'development_plan';
    case MeetingScheduled = 'meeting_scheduled';
    case MeetingReminder = 'meeting_reminder';
    case MeetingReport = 'meeting_report';
    case ActionItemAssigned = 'action_item_assigned';
    case EngagementAlert = 'engagement_alert';
    case CohortObjective = 'cohort_objective';

    // Messages and announcements (Phase 14).
    case DirectMessage = 'direct_message';
    case MessageMention = 'message_mention';
    case MessageReply = 'message_reply';
    case Announcement = 'announcement';
    case ChannelCreated = 'channel_created';
    case MessageDigest = 'message_digest';

    // Deadlines and reminders.
    case DeadlineReminder = 'deadline_reminder';
    case Overdue = 'overdue';

    public function category(): NotificationCategory
    {
        return match ($this) {
            self::MenteeCreated, self::InvitationDelivery, self::AccountActivated, self::MentorAssigned, self::MentorshipEnded => NotificationCategory::Account,
            self::ProjectCreated, self::ProjectMembership, self::TaskAssigned, self::TaskBlocker, self::TaskComment, self::MilestoneCompleted, self::ProjectClosed => NotificationCategory::Projects,
            self::TrainingAssigned, self::WeeklyReportSubmitted, self::WeeklyReportReviewed, self::DevelopmentGoal => NotificationCategory::Training,
            self::WorkSubmitted, self::SubmissionReviewed, self::CompetencyAssessed, self::EvaluationPublished => NotificationCategory::Reviews,
            self::InitialAssessmentPublished => NotificationCategory::Reviews,
            self::OnboardingProgress, self::OnboardingCompleted, self::OnboardingReminder, self::DevelopmentPlan, self::MeetingScheduled, self::MeetingReminder, self::MeetingReport, self::ActionItemAssigned, self::EngagementAlert, self::CohortObjective => NotificationCategory::Mentoring,
            self::DeadlineReminder, self::Overdue => NotificationCategory::Deadlines,
            self::DirectMessage, self::MessageMention, self::MessageReply, self::Announcement, self::ChannelCreated, self::MessageDigest => NotificationCategory::Messages,
        };
    }

    public function label(): string
    {
        return match ($this) {
            self::MenteeCreated => __('Mentees created by mentors'),
            self::InvitationDelivery => __('Invitation delivery'),
            self::AccountActivated => __('Account activations'),
            self::MentorAssigned => __('Mentor assignments'),
            self::MentorshipEnded => __('Ended mentorships'),
            self::ProjectCreated => __('New projects'),
            self::ProjectMembership => __('Project membership'),
            self::TaskAssigned => __('Task assignments'),
            self::TaskBlocker => __('Blocked tasks'),
            self::TaskComment => __('Task comments'),
            self::MilestoneCompleted => __('Completed milestones'),
            self::ProjectClosed => __('Closed projects'),
            self::TrainingAssigned => __('Training assignments'),
            self::WeeklyReportSubmitted => __('Submitted weekly reports'),
            self::WeeklyReportReviewed => __('Weekly report feedback'),
            self::DevelopmentGoal => __('Development goals'),
            self::WorkSubmitted => __('Work submitted for review'),
            self::SubmissionReviewed => __('Review decisions'),
            self::CompetencyAssessed => __('Competency assessments'),
            self::EvaluationPublished => __('Published evaluations'),
            self::DeadlineReminder => __('Deadline reminders'),
            self::Overdue => __('Overdue work'),
            self::OnboardingProgress => __('Onboarding progress'),
            self::OnboardingCompleted => __('Completed onboarding'),
            self::OnboardingReminder => __('Onboarding reminders'),
            self::InitialAssessmentPublished => __('Initial assessments'),
            self::DevelopmentPlan => __('Development plans'),
            self::MeetingScheduled => __('Meeting changes'),
            self::MeetingReminder => __('Meeting reminders'),
            self::MeetingReport => __('Meeting reports'),
            self::ActionItemAssigned => __('Follow-up actions'),
            self::EngagementAlert => __('Engagement alerts'),
            self::CohortObjective => __('Cohort objectives'),
            self::DirectMessage => __('Private messages'),
            self::MessageMention => __('Mentions'),
            self::MessageReply => __('Replies to your messages'),
            self::Announcement => __('Important announcements'),
            self::ChannelCreated => __('New channels'),
            self::MessageDigest => __('Unread message digest'),
        };
    }

    /** Singular label shown above the email heading. */
    public function emailLabel(): string
    {
        return match ($this) {
            self::MenteeCreated => __('New mentee'),
            self::InvitationDelivery => __('Account invitation'),
            self::AccountActivated => __('Account activated'),
            self::MentorAssigned => __('Mentor assignment'),
            self::MentorshipEnded => __('Mentorship ended'),
            self::ProjectCreated => __('New project'),
            self::ProjectMembership => __('Project membership'),
            self::TaskAssigned => __('Task assignment'),
            self::TaskBlocker => __('Task blocker'),
            self::TaskComment => __('Task comment'),
            self::MilestoneCompleted => __('Milestone completed'),
            self::ProjectClosed => __('Project closed'),
            self::TrainingAssigned => __('Training assignment'),
            self::WeeklyReportSubmitted => __('Weekly report'),
            self::WeeklyReportReviewed => __('Weekly report feedback'),
            self::DevelopmentGoal => __('Development goal'),
            self::WorkSubmitted => __('Review request'),
            self::SubmissionReviewed => __('Review decision'),
            self::CompetencyAssessed => __('Competency assessment'),
            self::EvaluationPublished => __('Project evaluation'),
            self::DeadlineReminder => __('Deadline reminder'),
            self::Overdue => __('Overdue work'),
            self::OnboardingProgress => __('Onboarding progress'),
            self::OnboardingCompleted => __('Onboarding completed'),
            self::OnboardingReminder => __('Onboarding reminder'),
            self::InitialAssessmentPublished => __('Initial assessment'),
            self::DevelopmentPlan => __('Development plan'),
            self::MeetingScheduled => __('Mentorship meeting'),
            self::MeetingReminder => __('Meeting reminder'),
            self::MeetingReport => __('Meeting report'),
            self::ActionItemAssigned => __('Follow-up action'),
            self::EngagementAlert => __('Engagement alert'),
            self::CohortObjective => __('Cohort objective'),
            self::DirectMessage => __('New message'),
            self::MessageMention => __('Mention'),
            self::MessageReply => __('Reply'),
            self::Announcement => __('Announcement'),
            self::ChannelCreated => __('New channel'),
            self::MessageDigest => __('Unread messages'),
        };
    }

    public function description(): string
    {
        return match ($this) {
            self::MenteeCreated => __('When a mentor creates and invites a new mentee.'),
            self::InvitationDelivery => __('When an invitation you are responsible for is delivered or cannot be delivered.'),
            self::AccountActivated => __('When an invited person activates their account.'),
            self::MentorAssigned => __('When a mentor is assigned to you, or a mentee to you.'),
            self::MentorshipEnded => __('When one of your mentorships ends.'),
            self::ProjectCreated => __('When a mentor creates a project.'),
            self::ProjectMembership => __('When you are added to or removed from a project.'),
            self::TaskAssigned => __('When you are assigned to, or removed from, a project task.'),
            self::TaskBlocker => __('When a task you follow is blocked or unblocked.'),
            self::TaskComment => __('When someone comments on a task you follow.'),
            self::MilestoneCompleted => __('When a milestone of one of your projects is completed.'),
            self::ProjectClosed => __('When one of your projects is closed.'),
            self::TrainingAssigned => __('When a mentor assigns you training.'),
            self::WeeklyReportSubmitted => __('When one of your mentees submits a weekly report.'),
            self::WeeklyReportReviewed => __('When your mentor gives feedback on your weekly report.'),
            self::DevelopmentGoal => __('When a development goal is assigned to you or achieved.'),
            self::WorkSubmitted => __('When a mentee submits work you can review.'),
            self::SubmissionReviewed => __('When your submitted work is validated or needs changes.'),
            self::CompetencyAssessed => __('When your mentor records a competency assessment.'),
            self::EvaluationPublished => __('When a project evaluation about you or your mentee is published.'),
            self::DeadlineReminder => __('The day before an assigned task or training is due.'),
            self::Overdue => __('When assigned work you follow passes its due date.'),
            self::OnboardingProgress => __('When a mentee completes a required onboarding step or is ready for approval.'),
            self::OnboardingCompleted => __("When a mentee's onboarding is approved."),
            self::OnboardingReminder => __('When required onboarding steps are still incomplete.'),
            self::InitialAssessmentPublished => __('When your mentor publishes an initial competency assessment.'),
            self::DevelopmentPlan => __('When a development plan is assigned, updated or closed, or receives feedback.'),
            self::MeetingScheduled => __('When a meeting you take part in is scheduled, rescheduled or cancelled.'),
            self::MeetingReminder => __('Before a meeting you take part in starts.'),
            self::MeetingReport => __('When the report of a meeting you took part in is published.'),
            self::ActionItemAssigned => __('When a follow-up action from a meeting is assigned to you.'),
            self::EngagementAlert => __('When a mentee you follow needs attention or a follow-up.'),
            self::CohortObjective => __('When you are responsible for a cohort objective, or one is achieved.'),
            self::DirectMessage => __('When someone sends you a private message (once until you read the conversation).'),
            self::MessageMention => __('When someone mentions you with @username.'),
            self::MessageReply => __('When someone replies to your message in a channel.'),
            self::Announcement => __('When an important or critical announcement is published for you.'),
            self::ChannelCreated => __('When a new channel is opened in one of your projects or cohorts.'),
            self::MessageDigest => __('A daily e-mail summary of conversations with unread messages (e-mail only).'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::MenteeCreated => 'user-plus',
            self::InvitationDelivery => 'envelope',
            self::AccountActivated => 'user-circle',
            self::MentorAssigned => 'user-group',
            self::MentorshipEnded => 'user-minus',
            self::ProjectCreated => 'folder-plus',
            self::ProjectMembership => 'users',
            self::TaskAssigned => 'folder',
            self::TaskBlocker => 'no-symbol',
            self::TaskComment => 'chat-bubble-left-ellipsis',
            self::MilestoneCompleted => 'flag',
            self::ProjectClosed => 'archive-box',
            self::TrainingAssigned => 'academic-cap',
            self::WeeklyReportSubmitted => 'document-text',
            self::WeeklyReportReviewed => 'chat-bubble-left-right',
            self::DevelopmentGoal => 'sparkles',
            self::WorkSubmitted => 'inbox-arrow-down',
            self::SubmissionReviewed => 'check-badge',
            self::CompetencyAssessed => 'chart-bar',
            self::EvaluationPublished => 'clipboard-document-check',
            self::DeadlineReminder => 'clock',
            self::Overdue => 'exclamation-triangle',
            self::OnboardingProgress => 'list-bullet',
            self::OnboardingCompleted => 'check-circle',
            self::OnboardingReminder => 'bell-alert',
            self::InitialAssessmentPublished => 'clipboard-document-list',
            self::DevelopmentPlan => 'map',
            self::MeetingScheduled => 'calendar-days',
            self::MeetingReminder => 'clock',
            self::MeetingReport => 'document-check',
            self::ActionItemAssigned => 'clipboard-document-check',
            self::EngagementAlert => 'exclamation-circle',
            self::CohortObjective => 'trophy',
            self::DirectMessage => 'chat-bubble-left-right',
            self::MessageMention => 'at-symbol',
            self::MessageReply => 'arrow-uturn-left',
            self::Announcement => 'megaphone',
            self::ChannelCreated => 'hashtag',
            self::MessageDigest => 'envelope',
        };
    }

    /**
     * Whether the recipient is usually expected to act. Notifier can override it per event
     * (an unblocked task or a delivered invitation needs nothing).
     */
    public function requiresAction(): bool
    {
        return in_array($this, [
            self::InvitationDelivery, self::TaskAssigned, self::TaskBlocker, self::TrainingAssigned,
            self::WeeklyReportSubmitted, self::WorkSubmitted, self::SubmissionReviewed, self::Overdue,
            self::OnboardingReminder, self::ActionItemAssigned, self::EngagementAlert,
        ], true);
    }

    /**
     * Channels offered in notification preferences. The digest is an e-mail by nature.
     *
     * @return list<string>
     */
    public function channels(): array
    {
        return $this === self::MessageDigest ? ['mail'] : ['database', 'mail'];
    }

    /**
     * Types a role can receive, shown in notification preferences. Super administrators
     * handle technical administration and receive no routine mentoring notifications.
     *
     * @return list<self>
     */
    public static function forRole(?Role $role): array
    {
        return match ($role) {
            Role::Admin => [
                self::MenteeCreated, self::InvitationDelivery, self::AccountActivated,
                self::ProjectCreated, self::TaskBlocker, self::ProjectClosed,
                self::OnboardingCompleted, self::MeetingScheduled, self::MeetingReminder, self::MeetingReport,
                self::ActionItemAssigned, self::EngagementAlert, self::CohortObjective, self::Overdue,
                self::DirectMessage, self::MessageMention, self::MessageReply, self::Announcement, self::MessageDigest,
            ],
            Role::Mentor => [
                self::InvitationDelivery, self::AccountActivated, self::MentorAssigned, self::MentorshipEnded,
                self::ProjectMembership, self::TaskBlocker, self::TaskComment, self::MilestoneCompleted, self::ProjectClosed,
                self::WeeklyReportSubmitted,
                self::WorkSubmitted, self::EvaluationPublished,
                self::OnboardingProgress, self::DevelopmentPlan, self::MeetingScheduled, self::MeetingReminder,
                self::MeetingReport, self::ActionItemAssigned, self::EngagementAlert, self::CohortObjective,
                self::Overdue,
                self::DirectMessage, self::MessageMention, self::MessageReply, self::Announcement, self::ChannelCreated, self::MessageDigest,
            ],
            Role::Mentee => [
                self::MentorAssigned, self::MentorshipEnded,
                self::ProjectMembership, self::TaskAssigned, self::TaskBlocker, self::TaskComment, self::MilestoneCompleted, self::ProjectClosed,
                self::TrainingAssigned, self::WeeklyReportReviewed, self::DevelopmentGoal,
                self::SubmissionReviewed, self::CompetencyAssessed, self::EvaluationPublished,
                self::OnboardingCompleted, self::OnboardingReminder, self::InitialAssessmentPublished, self::DevelopmentPlan,
                self::MeetingScheduled, self::MeetingReminder, self::MeetingReport, self::ActionItemAssigned,
                self::DeadlineReminder, self::Overdue,
                self::DirectMessage, self::MessageMention, self::MessageReply, self::Announcement, self::ChannelCreated, self::MessageDigest,
            ],
            default => [],
        };
    }
}
