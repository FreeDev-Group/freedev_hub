<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

#[Fillable(['key', 'subject', 'body', 'updated_by'])]
class EmailTemplate extends Model
{
    /**
     * Editable templates with their default content, language and placeholders. Each email has one
     * template per language; the English keys `password_reset` and `test_email` predate localization
     * and are kept so existing customizations still apply.
     *
     * Security, expiry and footer notices are added by the design system (App\Mail\Design\EmailContent),
     * so they cannot be removed by editing a template.
     *
     * @return array<string, array{label: string, base: string, locale: string, subject: string, body: string, placeholders: list<string>}>
     */
    public static function definitions(): array
    {
        return [
            'user_invitation_en' => [
                'label' => __('Account invitation'), 'base' => 'user_invitation', 'locale' => 'en',
                'subject' => 'You are invited to join :app',
                'body' => "Hello :name,\n\nWelcome to :app! An administrator has created an account for you with the :role role.\n\nChoose your password to activate your account and get started:\n\n:url",
                'placeholders' => [':name', ':role', ':app', ':url', ':expires'],
            ],
            'user_invitation_fr' => [
                'label' => __('Account invitation'), 'base' => 'user_invitation', 'locale' => 'fr',
                'subject' => 'Invitation à rejoindre :app',
                'body' => "Bonjour :name,\n\nBienvenue sur :app ! Un administrateur vous a créé un compte avec le rôle :role.\n\nChoisissez votre mot de passe pour activer votre compte et commencer :\n\n:url",
                'placeholders' => [':name', ':role', ':app', ':url', ':expires'],
            ],
            'password_reset' => [
                'label' => __('Password reset'), 'base' => 'password_reset', 'locale' => 'en',
                'subject' => 'Choose your :app password',
                'body' => "Hello :name,\n\nUse the button below to choose a new password for your :app account.\n\n:url",
                'placeholders' => [':name', ':app', ':url', ':expires'],
            ],
            'password_reset_fr' => [
                'label' => __('Password reset'), 'base' => 'password_reset', 'locale' => 'fr',
                'subject' => 'Choisissez votre mot de passe :app',
                'body' => "Bonjour :name,\n\nUtilisez le bouton ci-dessous pour choisir un nouveau mot de passe pour votre compte :app.\n\n:url",
                'placeholders' => [':name', ':app', ':url', ':expires'],
            ],
            'test_email' => [
                'label' => __('SMTP test email'), 'base' => 'test_email', 'locale' => 'en',
                'subject' => ':app test email',
                'body' => "Hello :name,\n\nThis message confirms that :app can send email with the current SMTP configuration.",
                'placeholders' => [':name', ':app'],
            ],
            'test_email_fr' => [
                'label' => __('SMTP test email'), 'base' => 'test_email', 'locale' => 'fr',
                'subject' => 'E-mail de test :app',
                'body' => "Bonjour :name,\n\nCe message confirme que :app peut envoyer des e-mails avec la configuration SMTP actuelle.",
                'placeholders' => [':name', ':app'],
            ],
        ];
    }

    /**
     * The template key for an email in a language, falling back to English.
     */
    public static function keyFor(string $base, ?string $locale = null): string
    {
        $locale ??= app()->getLocale();
        $definitions = self::definitions();

        foreach ([$locale, 'en'] as $candidate) {
            foreach ($definitions as $key => $definition) {
                if ($definition['base'] === $base && $definition['locale'] === $candidate) {
                    return $key;
                }
            }
        }

        throw new \InvalidArgumentException("Unknown email template [{$base}].");
    }

    /**
     * @param  array<string, string>  $replace
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function render(string $key, array $replace): array
    {
        $definition = self::definitions()[$key];
        $template = self::where('key', $key)->first();

        return self::split(
            strtr($template?->subject ?? $definition['subject'], $replace),
            strtr($template?->body ?? $definition['body'], $replace),
        );
    }

    /**
     * Blank lines separate paragraphs.
     *
     * @return array{subject: string, paragraphs: list<string>}
     */
    public static function split(string $subject, string $body): array
    {
        return [
            'subject' => $subject,
            'paragraphs' => array_values(array_filter(array_map('trim', preg_split("/\n\s*\n/", $body)))),
        ];
    }
}
