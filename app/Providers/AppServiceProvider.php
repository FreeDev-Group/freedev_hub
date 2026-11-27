<?php

namespace App\Providers;

use App\Enums\Feature;
use App\Enums\Role;
use App\Models\EmailDelivery;
use App\Models\EmailTemplate;
use App\Models\Task;
use App\Models\TrainingAssignment;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\ConfigurationApplier;
use App\Services\System\Features;
use App\Services\System\SystemSettings;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\Relation;
use Illuminate\Http\Middleware\TrustProxies;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Throwable;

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

        // @feature('weekly_reports') ... @endfeature
        Blade::if('feature', fn (string $feature) => $this->app->make(Features::class)->enabled(Feature::from($feature)));

        // Settings managed in System Administration override .env values in memory.
        $this->app->make(ConfigurationApplier::class)->apply();

        ResetPassword::toMailUsing(fn (User $user, string $token) => self::templatedMail('password_reset', $user, [
            ':url' => url(route('password.reset', ['token' => $token, 'email' => $user->getEmailForPasswordReset()], false)),
            ':expires' => (string) config('auth.passwords.users.expire'),
        ], __('Set password')));

        Event::listen(MessageSent::class, function (MessageSent $event) {
            rescue(fn () => EmailDelivery::create([
                'recipient' => mb_substr(collect($event->message->getTo())->map->getAddress()->join(', '), 0, 255),
                'subject' => mb_substr((string) $event->message->getSubject(), 0, 255),
                'status' => 'sent',
                'created_at' => now(),
            ]), report: false);
        });

        Event::listen(Login::class, function (Login $event) {
            if ($event->user instanceof User && $event->user->hasRoleEnum(Role::SuperAdmin)) {
                rescue(fn () => app(AuditLogger::class)->record('auth.super_admin_login', $event->user, actor: $event->user), report: false);
            }
        });
    }

    /**
     * Builds a mail message from an editable template. Paragraphs equal to the
     * :url placeholder become the call-to-action button.
     *
     * @param  array<string, string>  $replace
     */
    public static function templatedMail(string $key, User $user, array $replace = [], ?string $action = null): MailMessage
    {
        $replace += [':name' => $user->name, ':app' => (string) config('app.name')];
        $url = $replace[':url'] ?? null;

        try {
            $content = EmailTemplate::render($key, $replace);
        } catch (Throwable) {
            $content = ['subject' => strtr(EmailTemplate::definitions()[$key]['subject'], $replace), 'paragraphs' => []];
        }

        $message = (new MailMessage)->subject($content['subject']);

        foreach ($content['paragraphs'] as $paragraph) {
            $url !== null && $paragraph === $url
                ? $message->action($action ?? __('Open'), $url)
                : $message->line($paragraph);
        }

        return $message;
    }
}
