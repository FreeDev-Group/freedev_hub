<?php

namespace App\Support;

use App\Enums\Feature;
use App\Enums\Permission;
use App\Models\Announcement;
use App\Models\Cohort;
use App\Models\Meeting;
use App\Models\Project;
use App\Models\Resource;
use App\Models\Training;
use App\Models\User;
use App\Services\System\Features;

/**
 * Creation and workflow shortcuts for the top bar and command palette.
 * Each action is listed only when the user may perform it.
 */
class QuickActions
{
    /**
     * @return list<array{label: string, icon: string, url: string}>
     */
    public static function for(User $user): array
    {
        $features = app(Features::class);

        $actions = [
            [$user->can('create', User::class), __('New user'), 'user-plus', fn () => route('admin.users.create')],
            [$user->can('create', Cohort::class), __('New cohort'), 'rectangle-group', fn () => route('admin.cohorts.index', ['new' => 1])],
            [$user->can(Permission::ManageMentorships->value), __('Assign a mentor'), 'link', fn () => route('admin.mentorships.index')],
            [$user->can('createMentee'), __('Add mentee'), 'user-plus', fn () => route('mentees.index', ['new' => 1])],
            [$user->can('create', Project::class), __('New project'), 'folder-plus', fn () => route('projects.index', ['new' => 1])],
            [$user->can('manage', Training::class), __('New training'), 'academic-cap', fn () => route('trainings.index', ['new' => 1])],
            [$user->can(Permission::ReviewSubmissions->value), __('Review submissions'), 'check-badge', fn () => route('reviews.index')],
            [$user->can('create', Meeting::class), __('Schedule meeting'), 'calendar-days', fn () => route('meetings.index', ['new' => 1])],
            [$features->enabled(Feature::Communication) && $user->can('create', Announcement::class), __('New announcement'), 'megaphone', fn () => route('announcements.index', ['new' => 1])],
            [$user->can(Permission::EvaluateMentees->value), __('Write evaluations'), 'clipboard-document-check', fn () => route('evaluations.index')],
            [$user->can(Permission::SubmitWork->value), __('My training'), 'academic-cap', fn () => route('trainings.index', ['tab' => 'mine'])],
            [$user->can(Permission::SubmitWork->value) && $features->enabled(Feature::WeeklyReports), __('Write weekly report'), 'document-text', fn () => route('reports.index')],
            [$user->can('manage', Resource::class), __('New resource'), 'book-open', fn () => route('system.resources', ['new' => 1])],
        ];

        return array_values(array_map(
            fn (array $a) => ['label' => $a[1], 'icon' => $a[2], 'url' => $a[3]()],
            array_filter($actions, fn (array $a) => $a[0]),
        ));
    }
}
