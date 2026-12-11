<?php

namespace App\Providers;

use App\Enums\Feature;
use App\Enums\Role;
use App\Mail\Design\TransactionalEmails;
use App\Models\EmailDelivery;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Policies\MenteeAccountPolicy;
use App\Services\System\AuditLogger;
use App\Services\System\ConfigurationApplier;
use App\Services\System\Features;
use App\Services\System\MailTester;
use App\Services\System\SystemSettings;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(SystemSettings::class);
        $this->app->singleton(Features::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        if ($proxies = config('app.trusted_proxies')) {
            TrustProxies::at($proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        // Surface N+1 queries outside production.
        Model::preventLazyLoading(! $this->app->isProduction());

        // Stable aliases for reviewable work stored in submissions.submittable_type.
        Relation::morphMap([
            'task' => Task::class,
            'training_assignment' => TrainingAssignment::class,
        ]);

        // Mentor-managed mentee accounts (dedicated policy, see MenteeAccountPolicy).
        Gate::define('createMentee', [MenteeAccountPolicy::class, 'create']);
        Gate::define('resendMenteeInvitation', [MenteeAccountPolicy::class, 'resendInvitation']);

        // @feature('weekly_reports') ... @endfeature
        Blade::if('feature', fn (string $feature) => $this->app->make(Features::class)->enabled(Feature::from($feature)));

        // Settings managed in System Administration override .env values in memory.
        $this->app->make(ConfigurationApplier::class)->apply();

        // Password reset / set-password links, in the recipient's language (User::preferredLocale()).
        ResetPassword::toMailUsing(fn (User $user, string $token) => TransactionalEmails::passwordReset(
            $user,
            url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)),
            (int) config('auth.passwords.users.expire'),
        )->toMailMessage());

        // "sent" only when a real transport accepted the message; log/array mailers deliver nothing.
        Event::listen(MessageSent::class, function (MessageSent $event) {
            $undeliverable = MailTester::undeliverableReason();

            rescue(fn () => EmailDelivery::create([
                'recipient' => mb_substr(collect($event->message->getTo())->map->getAddress()->join(', '), 0, 255),
                'subject' => mb_substr((string) $event->message->getSubject(), 0, 255),
                'status' => $undeliverable ? 'not_delivered' : 'sent',
                'error' => $undeliverable ? mb_substr($undeliverable, 0, 255) : null,
                'created_at' => now(),
            ]), report: false);
        });

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User && $event->user->hasRoleEnum(Role::SuperAdmin)) {
                rescue(fn () => app(AuditLogger::class)->record('auth.super_admin_login', $event->user, actor: $event->user), report: false);
            }
        });
    }
}
