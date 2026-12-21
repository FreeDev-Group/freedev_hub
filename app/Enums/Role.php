<?php

namespace App\Enums;

use App\Enums\Contracts\HasBadge;

enum Role: string implements HasBadge
{
    /** Technical administration: settings, security, integrations, shared resources. */
    case SuperAdmin = 'super_admin';
    case Admin = 'admin';
    case Mentor = 'mentor';
    case Mentee = 'mentee';

    public function label(): string
    {
        return match ($this) {
            self::SuperAdmin => __('Super administrator'),
            self::Admin => __('Administrator'),
            self::Mentor => __('Mentor'),
            self::Mentee => __('Mentee'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::SuperAdmin => 'red',
            self::Admin => 'violet',
            self::Mentor => 'blue',
            self::Mentee => 'emerald',
        };
    }

    /**
     * Default permissions granted to the role.
     *
     * @return list<Permission>
     */
    public function permissions(): array
    {
        return match ($this) {
            self::SuperAdmin => [
                Permission::ManageSystem,
                Permission::ManageResources,
                Permission::ViewResources,
                Permission::ManageAi,
            ],
            self::Admin => [
                Permission::ViewResources,
                Permission::ManageUsers,
                Permission::ManageRoles,
                Permission::ManageCohorts,
                Permission::ManageMentorships,
                Permission::ManageSkills,
                Permission::ManageTrainings,
                Permission::ViewTrainingCatalog,
                Permission::ViewProjects,
                Permission::ViewAllProjects,
                Permission::ManageEvaluationTemplates,
                Permission::ViewPlatformAnalytics,
                Permission::UseAi,
                Permission::MonitorMentorship,
                Permission::ConfigureMentorship,
                Permission::ManageMeetings,
                Permission::ManageCohortObjectives,
                Permission::UseMessaging,
                Permission::ModerateCommunication,
                Permission::PublishAnnouncements,
            ],
            self::Mentor => [
                Permission::ViewResources,
                Permission::ManageMentees,
                Permission::CreateMentees,
                Permission::ManageTrainings,
                Permission::ViewTrainingCatalog,
                Permission::ViewProjects,
                Permission::AssignWork,
                Permission::ReviewSubmissions,
                Permission::AssessCompetencies,
                Permission::EvaluateMentees,
                Permission::UseAi,
                Permission::ManageMeetings,
                Permission::UseMessaging,
            ],
            self::Mentee => [
                Permission::ViewResources,
                Permission::SubmitWork,
                Permission::ViewTrainingCatalog,
                Permission::ViewProjects,
                Permission::ViewOwnProgress,
                Permission::UseAi,
                Permission::UseMessaging,
            ],
        };
    }

    /**
     * Roles administrators may assign. Super administrators are managed only
     * from System Administration.
     *
     * @return list<self>
     */
    public static function assignable(): array
    {
        return [self::Admin, self::Mentor, self::Mentee];
    }

    /**
     * Roles ordered by precedence, used to resolve a user's primary role.
     *
     * @return list<self>
     */
    public static function byPrecedence(): array
    {
        return [self::SuperAdmin, self::Admin, self::Mentor, self::Mentee];
    }
}
