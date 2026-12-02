<?php

namespace App\Services\System;

use Illuminate\Support\Facades\Config;

/**
 * Applies validated settings to the runtime configuration on every request.
 * The .env file is never modified; settings override it in memory only.
 */
class ConfigurationApplier
{
    public function __construct(protected SystemSettings $settings) {}

    public function apply(): void
    {
        if ($name = $this->settings->get('general.app_name')) {
            Config::set('app.name', $name);
        }

        if ($locale = $this->settings->get('general.default_locale')) {
            Config::set('app.locale', $locale);
            app()->setLocale($locale);
        }

        if ($timezone = $this->settings->get('general.timezone')) {
            Config::set('app.timezone', $timezone);
            date_default_timezone_set($timezone);
        }

        if ($expiry = $this->settings->get('general.password_link_expiry')) {
            Config::set('auth.passwords.users.expire', $expiry);
        }

        Config::set('auth.passwords.invitations.expire', 60 * (int) $this->settings->get('general.invitation_expiry_hours'));

        // Mail configuration from .env, captured once per application and restored when SMTP settings are disabled.
        if (config('system.environment_mail') === null) {
            Config::set('system.environment_mail', ['mail.default' => config('mail.default'), 'mail.mailers.smtp' => config('mail.mailers.smtp'), 'mail.from' => config('mail.from')]);
        }

        $mail = $this->settings->get('mail.enabled')
            ? self::mailConfig($this->settings->values('mail') + ['mail.password' => $this->settings->get('mail.password')])
            : config('system.environment_mail');

        if (collect($mail)->contains(fn ($value, $key) => config($key) !== $value)) {
            Config::set($mail);
            // Mailers already built (e.g. by a queue worker) keep their transport: rebuild them from the new config.
            if (app()->resolved('mail.manager') && method_exists(app('mail.manager'), 'forgetMailers')) {
                app('mail.manager')->forgetMailers();
            }
            app()->forgetInstance('mailer');
        }
    }

    /**
     * @param  array<string, mixed>  $mail  values keyed like the settings (mail.host, ...)
     * @return array<string, mixed>
     */
    public static function mailConfig(array $mail): array
    {
        return [
            'mail.default' => 'smtp',
            'mail.mailers.smtp.transport' => 'smtp',
            'mail.mailers.smtp.host' => $mail['mail.host'],
            'mail.mailers.smtp.port' => (int) $mail['mail.port'],
            'mail.mailers.smtp.scheme' => $mail['mail.encryption'] === 'ssl' ? 'smtps' : 'smtp',
            'mail.mailers.smtp.username' => $mail['mail.username'] ?: null,
            'mail.mailers.smtp.password' => $mail['mail.password'] ?: null,
            'mail.mailers.smtp.auto_tls' => $mail['mail.encryption'] !== 'none',
            'mail.mailers.smtp.timeout' => 10,
            'mail.from.address' => $mail['mail.from_address'],
            'mail.from.name' => $mail['mail.from_name'] ?: config('app.name'),
        ];
    }
}
