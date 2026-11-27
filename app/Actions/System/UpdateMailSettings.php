<?php

namespace App\Actions\System;

use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\MailTester;
use App\Services\System\SystemSettings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * Validates SMTP settings and, when SMTP is enabled, opens a connection with
 * the candidate values first. Nothing is stored if the test fails, so the
 * previous working configuration stays active.
 */
class UpdateMailSettings
{
    public function __construct(protected SystemSettings $settings, protected MailTester $tester, protected AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $input  keys like mail.host; blank mail.password keeps the stored one
     */
    public function handle(User $actor, array $input): void
    {
        $nested = ['mail' => collect($input)->mapWithKeys(fn ($v, $k) => [str_replace('mail.', '', $k) => $v])->all()];
        $data = Validator::make($nested, SystemSettings::rules('mail'), [], [
            'mail.host' => __('host'), 'mail.port' => __('port'), 'mail.from_address' => __('sender address'),
        ])->validate();

        $values = collect(SystemSettings::definitions()['mail'])->keys()->mapWithKeys(fn ($key) => [$key => data_get($data, $key)])->all();
        $values['mail.enabled'] = (bool) $values['mail.enabled'];

        if ($values['mail.enabled']) {
            $candidate = $values;
            $candidate['mail.password'] = filled($values['mail.password']) ? $values['mail.password'] : $this->settings->get('mail.password');
            $result = $this->tester->test($candidate);

            if (! $result['ok']) {
                throw ValidationException::withMessages(['mail.host' => __('Connection test failed, settings were not saved: :error', ['error' => $result['message']])]);
            }
        }

        $changes = $this->settings->update('mail', $values, $actor);

        if ($changes !== []) {
            $this->audit->record('settings.mail_updated', null, ['changes' => $changes], $actor);
        }
    }
}
