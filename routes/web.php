<?php

use App\Http\Controllers\AccountActivationController;
use App\Http\Controllers\BrandingLogoController;
use App\Http\Controllers\DashboardController;
use App\Http\Controllers\GitHubAccountController;
use App\Http\Controllers\LocaleController;
use App\Http\Controllers\MeetingAttachmentController;
use App\Http\Controllers\MessageAttachmentController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\ResourceFileController;
use App\Http\Controllers\SubmissionEvidenceController;
use App\Http\Controllers\TaskAttachmentController;
use App\Livewire\Admin\Cohorts\Index as CohortIndex;
use App\Livewire\Admin\EvaluationTemplates\Index as EvaluationTemplateIndex;
use App\Livewire\Admin\Mentorship\Settings as MentorshipSettings;
use App\Livewire\Admin\Mentorships\Index as MentorshipIndex;
use App\Livewire\Admin\Skills\Index as SkillIndex;
use App\Livewire\Admin\Users\Form as UserForm;
use App\Livewire\Admin\Users\Index as UserIndex;
use App\Livewire\AI\Chat as AiChat;
use App\Livewire\Announcements\Index as AnnouncementIndex;
use App\Livewire\Assessments\Show as AssessmentShow;
use App\Livewire\Calendar\Index as CalendarIndex;
use App\Livewire\CohortObjectives\Index as CohortObjectiveIndex;
use App\Livewire\CohortObjectives\Show as CohortObjectiveShow;
use App\Livewire\Engagement\Index as EngagementIndex;
use App\Livewire\Evaluations\Index as EvaluationIndex;
use App\Livewire\Evaluations\Show as EvaluationShow;
use App\Livewire\Inbox\Index as InboxIndex;
use App\Livewire\Meetings\Index as MeetingIndex;
use App\Livewire\Meetings\Show as MeetingShow;
use App\Livewire\Mentees\Index as MenteeIndex;
use App\Livewire\Mentees\Show as MenteeShow;
use App\Livewire\Messages\Moderation as MessageModeration;
use App\Livewire\Messages\Search as MessageSearch;
use App\Livewire\Messages\Workspace as MessageWorkspace;
use App\Livewire\Notifications\Index as NotificationIndex;
use App\Livewire\Onboarding\Index as OnboardingIndex;
use App\Livewire\Plans\Index as PlanIndex;
use App\Livewire\Plans\Show as PlanShow;
use App\Livewire\Progress\Show as ProgressShow;
use App\Livewire\Projects\Index as ProjectIndex;
use App\Livewire\Projects\Show as ProjectShow;
use App\Livewire\Reports\Index as ReportIndex;
use App\Livewire\Resources\Index as ResourceIndex;
use App\Livewire\Reviews\Index as ReviewIndex;
use App\Livewire\Reviews\Show as ReviewShow;
use App\Livewire\Settings\GitHub as GitHubSettings;
use App\Livewire\Settings\Notifications as NotificationSettings;
use App\Livewire\Settings\Password;
use App\Livewire\Settings\Profile;
use App\Livewire\Settings\TwoFactor;
use App\Livewire\System;
use App\Livewire\Trainings\Index as TrainingIndex;
use App\Livewire\Trainings\Paths as LearningPaths;
use Illuminate\Support\Facades\Route;

Route::redirect('/', '/dashboard');

Route::get('branding/logo', BrandingLogoController::class)->name('branding.logo');

// Account invitations (single-use, expiring links emailed by SendUserInvitation).
Route::middleware('guest')->controller(AccountActivationController::class)->group(function () {
    Route::get('invitation/{token}', 'show')->middleware('throttle:30,1')->name('invitation.show');
    Route::post('invitation', 'store')->middleware('throttle:6,1')->name('invitation.store');
});

Route::middleware('auth')->group(function () {
    Route::get('dashboard', DashboardController::class)->name('dashboard');

    // Workspace shell: inbox, calendar, notifications, language.
    Route::get('inbox', InboxIndex::class)->name('inbox');
    Route::get('calendar', CalendarIndex::class)->name('calendar');
    Route::get('notifications', NotificationIndex::class)->name('notifications.index');
    Route::get('notifications/{notification}/open', [NotificationController::class, 'open'])->name('notifications.open');
    Route::post('locale', LocaleController::class)->name('locale.update');

    // Mentorship (authorization enforced in components via policies).
    Route::get('mentees', MenteeIndex::class)->name('mentees.index');
    Route::get('mentees/{mentee}', MenteeShow::class)->name('mentees.show');
    Route::get('progress/{mentee?}', ProgressShow::class)->name('progress.show');
    Route::get('weekly-reports', ReportIndex::class)->middleware('feature:weekly_reports')->name('reports.index');

    // Advanced mentorship management (Phase 11; policies enforced in components).
    Route::get('onboarding', OnboardingIndex::class)->name('onboarding.index');
    Route::get('assessments/{assessment}', AssessmentShow::class)->name('assessments.show');
    Route::get('plans', PlanIndex::class)->name('plans.index');
    Route::get('plans/{plan}', PlanShow::class)->name('plans.show');
    Route::get('meetings', MeetingIndex::class)->name('meetings.index');
    Route::get('meetings/{meeting}', MeetingShow::class)->name('meetings.show');
    Route::get('meeting-attachments/{attachment}', MeetingAttachmentController::class)->name('meeting-attachments.show');
    Route::get('engagement', EngagementIndex::class)->name('engagement.index');
    Route::get('cohort-objectives', CohortObjectiveIndex::class)->name('cohort-objectives.index');
    Route::get('cohort-objectives/{objective}', CohortObjectiveShow::class)->name('cohort-objectives.show');

    // Communication (Phase 14; CommunicationAccess and policies enforced in components).
    Route::middleware('feature:communication')->group(function () {
        Route::get('messages/search', MessageSearch::class)->name('messages.search');
        Route::get('messages/{conversation?}', MessageWorkspace::class)->name('messages.index');
        Route::get('message-attachments/{attachment}', MessageAttachmentController::class)->middleware('throttle:120,1')->name('message-attachments.show');
        Route::get('announcements', AnnouncementIndex::class)->name('announcements.index');
        Route::get('communication/moderation', MessageModeration::class)->name('communication.moderation');
    });

    // Projects and tasks.
    Route::get('projects', ProjectIndex::class)->name('projects.index');
    Route::get('projects/{project}', ProjectShow::class)->name('projects.show');
    Route::get('attachments/{attachment}', TaskAttachmentController::class)->name('attachments.show');

    // Review center.
    Route::get('reviews', ReviewIndex::class)->name('reviews.index');
    Route::get('reviews/{submission}', ReviewShow::class)->name('reviews.show');
    Route::get('evidence/{evidence}', SubmissionEvidenceController::class)->name('evidence.show');

    // Project performance evaluations.
    Route::get('evaluations', EvaluationIndex::class)->name('evaluations.index');
    Route::get('evaluations/{evaluation}', EvaluationShow::class)->name('evaluations.show');

    // Competencies and training.
    Route::get('training', TrainingIndex::class)->name('trainings.index');
    Route::get('training/paths', LearningPaths::class)->middleware('feature:learning_paths')->name('trainings.paths');

    // Resource Center.
    Route::middleware('feature:resource_center')->group(function () {
        Route::get('resources', ResourceIndex::class)->name('resources.index');
        Route::get('resources/{resource}/file', ResourceFileController::class)->name('resources.file');
    });

    // FreeDev AI (private conversations; AiConversationPolicy, module off unless enabled).
    Route::get('ai/{conversation?}', AiChat::class)->middleware('feature:ai_assistant')->name('ai.index');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::get('users', UserIndex::class)->name('users.index');
        Route::get('users/create', UserForm::class)->name('users.create');
        Route::get('users/{user}/edit', UserForm::class)->name('users.edit');
        Route::get('cohorts', CohortIndex::class)->name('cohorts.index');
        Route::get('mentorships', MentorshipIndex::class)->name('mentorships.index');
        Route::get('skills', SkillIndex::class)->name('skills.index');
        Route::get('evaluation-templates', EvaluationTemplateIndex::class)->name('evaluation-templates.index');
        Route::get('mentorship-settings', MentorshipSettings::class)->name('mentorship-settings');
    });

    Route::redirect('settings', 'settings/profile');
    Route::get('settings/profile', Profile::class)->name('settings.profile');
    Route::get('settings/password', Password::class)->name('settings.password');
    Route::view('settings/appearance', 'settings.appearance')->name('settings.appearance');
    // Password confirmed before the page (Fortify confirmPassword option), so enrollment actions run on the
    // first click instead of bouncing through the confirmation screen; actions still re-check the timeout.
    Route::get('settings/two-factor', TwoFactor::class)
        ->middleware('password.confirm:password.confirm,'.config('system.reauth_timeout'))
        ->name('settings.two-factor');
    Route::get('settings/notifications', NotificationSettings::class)->name('settings.notifications');
    Route::get('settings/github', GitHubSettings::class)->name('settings.github');
    Route::get('github/connect', [GitHubAccountController::class, 'connect'])->middleware('throttle:10,1')->name('github.connect');
    Route::get('github/callback', [GitHubAccountController::class, 'callback'])->middleware('throttle:10,1')->name('github.callback');

    // System Administration (super administrators): 2FA required, recent password confirmation.
    Route::prefix('system')->name('system.')
        ->middleware(['can:manage,App\Models\SystemSetting', 'two-factor.super-admin', 'password.confirm:password.confirm,900'])
        ->group(function () {
            Route::get('/', System\Dashboard::class)->name('dashboard');
            Route::get('general', System\General::class)->name('general');
            Route::get('mail', System\Mail::class)->name('mail');
            Route::get('integrations', System\Integrations::class)->name('integrations');
            Route::get('resources', System\Resources::class)->name('resources');
            Route::get('features', System\Features::class)->name('features');
            Route::get('ai', System\Ai::class)->name('ai');
            Route::get('communication', System\Communication::class)->name('communication');
            Route::get('health', System\Health::class)->name('health');
            Route::get('security', System\Security::class)->name('security');
            Route::get('audit', System\AuditLog::class)->name('audit');
        });
});
