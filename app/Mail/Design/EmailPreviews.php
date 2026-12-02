<?php

namespace App\Mail\Design;

use App\Enums\Role;
use App\Models\EmailTemplate;
use App\Models\User;
use Illuminate\Support\Traits\Localizable;
use Spatie\Permission\Models\Role as RoleModel;

/**
 * Renders editable templates with sample data for System Administration → Mail.
 * Nothing is stored or sent, and sample links never contain a real token.
 */
class EmailPreviews
{
    use Localizable;

    public const SAMPLE_TOKEN = 'preview-only';

    /**
     * @param  array{subject: string, body: string}|null  $override  unsaved template text
     * @return array{subject: string, html: string, text: string, locale: string}
     */
    public function render(string $key, User $viewer, ?array $override = null): array
    {
        $definition = EmailTemplate::definitions()[$key] ?? throw new \InvalidArgumentException("Unknown email template [{$key}].");

        return $this->withLocale($definition['locale'], function () use ($definition, $viewer, $override) {
            $email = match ($definition['base']) {
                'user_invitation' => TransactionalEmails::invitation(
                    $this->sampleUser($viewer, $definition['locale']),
                    url(route('invitation.show', ['token' => self::SAMPLE_TOKEN, 'email' => $viewer->email], false)),
                    now()->addMinutes((int) config('auth.passwords.invitations.expire')),
                    $override,
                ),
                'password_reset' => TransactionalEmails::passwordReset(
                    $viewer,
                    url(route('password.reset', ['token' => self::SAMPLE_TOKEN, 'email' => $viewer->email], false)),
                    (int) config('auth.passwords.users.expire'),
                    $override,
                ),
                'test_email' => TransactionalEmails::smtpTest($viewer, $override),
            };

            return ['subject' => $email->subject, 'html' => $email->render(), 'text' => $email->renderText(), 'locale' => $definition['locale']];
        });
    }

    /**
     * An unsaved mentor account named after the viewer.
     */
    private function sampleUser(User $viewer, string $locale): User
    {
        $user = new User(['name' => $viewer->name, 'email' => $viewer->email, 'locale' => $locale]);
        $user->setRelation('roles', collect([new RoleModel(['name' => Role::Mentor->value, 'guard_name' => 'web'])]));

        return $user;
    }
}
