<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Models\Announcement;
use App\Models\DevelopmentPlan;
use App\Models\Meeting;
use App\Models\User;
use App\Services\CalendarEvents;
use App\Services\System\Features;
use Closure;
use Illuminate\Support\Facades\Route;

/**
 * Role-aware sidebar navigation.
 *
 * Items are shown only when their route is registered and the user holds the
 * required permission, so modules appear as they are delivered.
 */
class Navigation
{
    /**
     * @return array<string, list<array{label: string, route: string, icon: string, permission: ?Permission, feature: ?Feature, active: string}>>
     */
    protected static function definition(): array
    {
        return [
            'Workspace' => [
                self::item('Dashboard', 'dashboard', 'home'),
                self::item('Inbox', 'inbox', 'inbox'),
                self::item('Messages', 'messages.index', 'chat-bubble-left-right', Permission::UseMessaging, 'messages.*', Feature::Communication),
                self::item('Announcements', 'announcements.index', 'megaphone', active: 'announcements.*', feature: Feature::Communication, when: fn (User $u) => $u->can('viewAny', Announcement::class)),
                self::item('Calendar', 'calendar', 'calendar', when: fn (User $u) => app(CalendarEvents::class)->availableTypes($u) !== []),
                self::item('Projects', 'projects.index', 'folder', Permission::ViewProjects, 'projects.*'),
                self::item('Training', 'trainings.index', 'academic-cap', Permission::ViewTrainingCatalog, 'trainings.*'),
                self::item('Weekly reports', 'reports.index', 'document-text', Permission::SubmitWork, feature: Feature::WeeklyReports),
                self::item('My progress', 'progress.show', 'chart-bar', Permission::ViewOwnProgress),
                self::item('Meetings', 'meetings.index', 'calendar-days', active: 'meetings.*', when: fn (User $u) => $u->can('viewAny', Meeting::class)),
                self::item('Development plans', 'plans.index', 'map', active: 'plans.*', when: fn (User $u) => $u->can('viewAny', DevelopmentPlan::class)),
                self::item('Resource Center', 'resources.index', 'book-open', Permission::ViewResources, 'resources.*', Feature::ResourceCenter),
                self::item('FreeDev AI', 'ai.index', 'sparkles', Permission::UseAi, 'ai.*', Feature::AiAssistant),
            ],
            'Mentoring' => [
                self::item('Mentees', 'mentees.index', 'user-group', Permission::ManageMentees, 'mentees.*'),
                self::item('Review center', 'reviews.index', 'check-badge', Permission::ReviewSubmissions, 'reviews.*'),
                self::item('Evaluations', 'evaluations.index', 'clipboard-document-check', Permission::EvaluateMentees, 'evaluations.*'),
                self::item('Onboarding', 'onboarding.index', 'list-bullet', when: $follows = fn (User $u) => $u->can(Permission::ManageMentees->value) || $u->can(Permission::MonitorMentorship->value)),
                self::item('Engagement', 'engagement.index', 'heart', when: $follows),
                self::item('Cohort objectives', 'cohort-objectives.index', 'trophy', active: 'cohort-objectives.*', when: $follows),
            ],
            'System' => [
                self::item('General settings', 'system.general', 'cog-6-tooth', Permission::ManageSystem),
                self::item('Mail and SMTP', 'system.mail', 'envelope', Permission::ManageSystem),
                self::item('Integrations', 'system.integrations', 'puzzle-piece', Permission::ManageSystem),
                self::item('Resources', 'system.resources', 'book-open', Permission::ManageResources),
                self::item('Feature management', 'system.features', 'adjustments-vertical', Permission::ManageSystem),
                self::item('Artificial Intelligence', 'system.ai', 'cpu-chip', Permission::ManageAi),
                self::item('Communication', 'system.communication', 'chat-bubble-left-right', Permission::ManageSystem),
                self::item('System health', 'system.health', 'heart', Permission::ManageSystem),
                self::item('Security', 'system.security', 'shield-check', Permission::ManageSystem),
                self::item('Audit log', 'system.audit', 'clipboard-document-list', Permission::ManageSystem),
            ],
            'Administration' => [
                self::item('Users', 'admin.users.index', 'users', Permission::ManageUsers, 'admin.users.*'),
                self::item('Mentorships', 'admin.mentorships.index', 'link', Permission::ManageMentorships, 'admin.mentorships.*'),
                self::item('Cohorts', 'admin.cohorts.index', 'rectangle-group', Permission::ManageCohorts, 'admin.cohorts.*'),
                self::item('Skills', 'admin.skills.index', 'puzzle-piece', Permission::ManageSkills, 'admin.skills.*'),
                self::item('Evaluation templates', 'admin.evaluation-templates.index', 'adjustments-horizontal', Permission::ManageEvaluationTemplates, 'admin.evaluation-templates.*'),
                self::item('Onboarding and assessment', 'admin.mentorship-settings', 'list-bullet', Permission::ConfigureMentorship),
                self::item('Communication moderation', 'communication.moderation', 'shield-exclamation', Permission::ModerateCommunication, feature: Feature::Communication),
            ],
        ];
    }

    /**
     * Navigation groups visible to the given user, keyed by translated heading.
     *
     * @return array<string, list<array{label: string, route: string, icon: string, permission: ?Permission, feature: ?Feature, active: string}>>
     */
    public static function for(User $user): array
    {
        $groups = [];

        foreach (self::definition() as $heading => $items) {
            $visible = array_values(array_filter(
                $items,
                fn (array $item) => Route::has($item['route'])
                    && ($item['permission'] === null || $user->can($item['permission']->value))
                    && ($item['feature'] === null || app(Features::class)->enabled($item['feature']))
                    && ($item['when'] === null || ($item['when'])($user)),
            ));

            if ($visible !== []) {
                $groups[__($heading)] = array_map(
                    fn (array $item) => [...$item, 'label' => __($item['label'])],
                    $visible,
                );
            }
        }

        return $groups;
    }

    /**
     * @return array{label: string, route: string, icon: string, permission: ?Permission, feature: ?Feature, active: string}
     */
    protected static function item(string $label, string $route, string $icon, ?Permission $permission = null, ?string $active = null, ?Feature $feature = null, ?Closure $when = null): array
    {
        return compact('label', 'route', 'icon', 'permission', 'feature', 'when') + ['active' => $active ?? $route];
    }
}
