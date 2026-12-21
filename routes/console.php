<?php

use App\Actions\Communication\PublishDueAnnouncements;
use App\Actions\Communication\RunCommunicationMaintenance;
use App\Actions\Communication\SendMessageDigests;
use App\Actions\Engagement\MonitorEngagement;
use App\Actions\Meetings\SendActionItemReminders;
use App\Actions\Meetings\SendMeetingReminders;
use App\Actions\Notifications\SendDeadlineReminders;
use App\Actions\Onboarding\SendOnboardingReminders;
use App\Actions\Onboarding\SyncOnboarding;
use App\Enums\Role;
use App\Jobs\SyncGitHubRepository;
use App\Models\GitHubSyncRun;
use App\Models\Repository;
use App\Models\User;
use App\Services\AI\AIChatService;
use App\Services\GitHub\GitHubClient;
use App\Services\System\AuditLogger;
use App\Services\System\EncryptionKeyValidator;
use App\Services\System\HealthMonitor;
use App\Services\System\LivewireEndpointValidator;
use Illuminate\Foundation\Inspiring;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schedule;
use Illuminate\Support\Facades\Validator;

Artisan::command('inspire', function () {
    $this->comment(Inspiring::quote());
})->purpose('Display an inspiring quote');

Artisan::command('system:heartbeat', function () {
    HealthMonitor::beat();
})->purpose('Record a scheduler heartbeat for System health');

Artisan::command('system:health-check', function (HealthMonitor $monitor) {
    foreach ($monitor->run() as $check => $result) {
        $this->line(str_pad($check, 14).$result['status']->value.'  '.$result['summary']);
    }
})->purpose('Run and store System health checks');

Artisan::command('system:create-super-admin {email} {--name=Super Administrator}', function (string $email) {
    if (User::where('email', $email)->exists()) {
        $this->error('An account already exists for this email. Super administrators are separate accounts.');

        return 1;
    }

    $password = $this->secret('Password (min. 12 characters)');
    $validator = Validator::make(['email' => $email, 'password' => $password], ['email' => ['required', 'email'], 'password' => ['required', 'string', 'min:12']]);

    if ($validator->fails()) {
        $this->error($validator->errors()->first());

        return 1;
    }

    $user = User::forceCreate(['name' => $this->option('name'), 'email' => strtolower($email), 'password' => $password, 'locale' => 'en', 'is_active' => true, 'activated_at' => now()]);
    $user->syncRoles([Role::SuperAdmin->value]);
    app(AuditLogger::class)->record('security.super_admin_created_cli', $user, ['email' => $user->email]);

    $this->info('Super administrator created. Two-factor setup is required on first access to System Administration.');
})->purpose('Create a super administrator account (bootstrap)');

Artisan::command('system:verify-encryption', function (EncryptionKeyValidator $validator) {
    // Read-only: never generates, rotates, prints or writes APP_KEY.
    $problems = $validator->configuredProblems();

    foreach ($problems as $problem) {
        $this->error($problem);
    }

    if ($problems !== []) {
        return 1;
    }

    $this->info('Encryption key valid for '.config('app.cipher').'; encrypter resolved.');
})->purpose('Verify APP_KEY encoding, length and cipher, and that the encrypter works (deployment gate)');

Artisan::command('system:verify-livewire', function (LivewireEndpointValidator $validator) {
    // Read-only: catches a route cache built under another APP_KEY/APP_DEBUG (Livewire's hashed endpoints).
    $problems = $validator->problems();

    foreach ($problems as $problem) {
        $this->error($problem);
    }

    if ($problems !== []) {
        return 1;
    }

    $this->info('Livewire script and update endpoints match the current configuration'.(app()->routesAreCached() ? ' (route cache).' : '.'));
})->purpose('Verify that Livewire hashed endpoints are routable (deployment gate)');

Schedule::command('system:heartbeat')->everyMinute();
Schedule::command('system:health-check')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('notifications:deadline-reminders', function (SendDeadlineReminders $action) {
    $this->info($action->handle().' reminder(s) sent.');
    $this->info($action->overdue().' overdue item(s) checked.');

    // Idempotency records only matter while an event can repeat (retries, reminders of the week).
    DB::table('notification_dispatches')->where('created_at', '<', now()->subDays(90))->delete();
})->purpose('Notify assignees of tasks and training due tomorrow, and followers of overdue work');

Schedule::command('notifications:deadline-reminders')->dailyAt('08:00')->withoutOverlapping();

Artisan::command('github:sync {--repository=* : Repository ids (default: all linked repositories)}', function (GitHubClient $client) {
    if (! $client->enabled()) {
        $this->warn('The GitHub integration is not enabled; nothing to synchronize.');

        return 0;
    }

    $count = 0;
    Repository::where('provider', 'github')
        ->when($this->option('repository'), fn ($q, $ids) => $q->whereKey($ids))
        ->each(function (Repository $repository) use (&$count) {
            SyncGitHubRepository::dispatch($repository, 'scheduled');
            $count++;
        });

    // Retention: delivery ids are only needed for replay protection.
    DB::table('github_webhook_deliveries')->where('received_at', '<', now()->subDays(14))->delete();
    GitHubSyncRun::where('started_at', '<', now()->subDays(90))->delete();

    $this->info("{$count} repository synchronization(s) queued.");
})->purpose('Queue GitHub reconciliation for linked repositories');

Schedule::command('github:sync')->hourly()->withoutOverlapping();

Artisan::command('ai:maintenance', function (AIChatService $chat) {
    // Answers left pending by a stopped worker, then retention (conversations and usage statistics).
    $recovered = $chat->recoverStale();
    $pruned = $chat->prune();

    $this->info("{$recovered} stale answer(s) failed; {$pruned['conversations']} conversation(s) and {$pruned['usage_logs']} usage log(s) pruned.");
})->purpose('Recover stale FreeDev AI generations and apply data retention');

Schedule::command('ai:maintenance')->everyFiveMinutes()->withoutOverlapping();

// ── Advanced mentorship management (Phase 11). Every command is idempotent (event keys, unique rows).

Artisan::command('mentorship:onboarding', function (SyncOnboarding $sync, SendOnboardingReminders $reminders) {
    $this->info($sync->handle().' automatic onboarding step(s) recorded.');
    $this->info($reminders->handle().' onboarding reminder(s) checked.');
})->purpose('Record automatic onboarding steps, notify mentors and remind mentees of incomplete onboarding');

Schedule::command('mentorship:onboarding')->hourly()->withoutOverlapping();

Artisan::command('mentorship:meeting-reminders', function (SendMeetingReminders $action) {
    $this->info($action->handle().' upcoming meeting(s) checked.');
})->purpose('Remind participants before mentorship meetings start');

Schedule::command('mentorship:meeting-reminders')->everyFifteenMinutes()->withoutOverlapping();

Artisan::command('mentorship:action-items', function (SendActionItemReminders $action) {
    $this->info($action->handle().' overdue follow-up action(s) checked.');
})->purpose('Notify assignees and organizers of overdue follow-up actions');

Schedule::command('mentorship:action-items')->dailyAt('08:15')->withoutOverlapping();

Artisan::command('mentorship:engagement', function (MonitorEngagement $action) {
    $counts = $action->handle();
    $this->info("{$counts['created']} alert(s) raised, {$counts['escalated']} escalated, {$counts['resolved']} resolved automatically.");
})->purpose('Evaluate mentee engagement indicators and raise follow-up alerts');

Schedule::command('mentorship:engagement')->dailyAt('07:00')->withoutOverlapping();

// ── Communication (Phase 14). Idempotent: announcement notifications are claimed once, digests keyed per day.

Artisan::command('communication:announcements', function (PublishDueAnnouncements $action) {
    $this->info($action->handle().' announcement notification(s) sent.');
})->purpose('Publish scheduled announcements and notify their audience (important and critical only)');

Schedule::command('communication:announcements')->everyFiveMinutes()->withoutOverlapping();

Artisan::command('communication:digest', function (SendMessageDigests $action) {
    $this->info($action->handle().' unread message digest(s) sent.');
})->purpose('E-mail a digest of unread conversations to users who enabled it');

Schedule::command('communication:digest')->dailyAt(config('communication.notifications.digest_time'))->withoutOverlapping();

Artisan::command('communication:maintenance', function (RunCommunicationMaintenance $action) {
    $result = $action->handle();
    $this->info("{$result['messages']} message(s) and {$result['files']} file(s) removed by the retention policy.");
})->purpose('Apply the message retention policy');

Schedule::command('communication:maintenance')->dailyAt('03:30')->withoutOverlapping();
