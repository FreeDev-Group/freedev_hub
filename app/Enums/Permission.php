<?php

namespace App\Enums;

enum Permission: string
{
    case ManageUsers = 'users.manage';
    case ManageRoles = 'roles.manage';
    case ManageCohorts = 'cohorts.manage';
    case ManageMentorships = 'mentorships.manage';
    case ManageSkills = 'skills.manage';
    case ManageTrainings = 'trainings.manage';
    case ViewTrainingCatalog = 'trainings.view';
    case ViewProjects = 'projects.view';
    case ViewAllProjects = 'projects.view-all';
    case ManageEvaluationTemplates = 'evaluation-templates.manage';
    case ViewPlatformAnalytics = 'analytics.view';
    case ManageMentees = 'mentees.manage';
    /** Mentors create and invite their own mentees (never other roles, never other mentors' mentees). */
    case CreateMentees = 'mentees.create';
    case AssignWork = 'work.assign';
    case ReviewSubmissions = 'submissions.review';
    case AssessCompetencies = 'competencies.assess';
    case EvaluateMentees = 'mentees.evaluate';
    case SubmitWork = 'work.submit';
    case ViewOwnProgress = 'progress.view-own';
    case ManageSystem = 'system.manage';
    case ManageResources = 'resources.manage';
    case ViewResources = 'resources.view';
    case UseAi = 'ai.use';
    case ManageAi = 'ai.manage';
    /** Organization-wide follow-up: onboarding, plans, meetings, engagement, cohort objectives (read). */
    case MonitorMentorship = 'mentorship.monitor';
    /** Onboarding checklist and initial assessment criteria. */
    case ConfigureMentorship = 'mentorship.configure';
    case ManageMeetings = 'meetings.manage';
    case ManageCohortObjectives = 'cohort-objectives.manage';
    /** Private messages and project, cohort and plan channels (access still follows memberships). */
    case UseMessaging = 'messages.use';
    /** Organizational channels and explicitly reported messages; never unrestricted access to private conversations. */
    case ModerateCommunication = 'communication.moderate';
    case PublishAnnouncements = 'announcements.publish';

    /**
     * @return list<string>
     */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
