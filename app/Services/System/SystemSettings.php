<?php

namespace App\Services\System;

use App\Enums\Locale;
use App\Models\SystemSetting;
use App\Models\User;
use App\Services\AI\AIProviderManager;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Typed platform settings stored in `system_settings`.
 *
 * Secrets are encrypted at rest and never returned by values(); the previous
 * value of each key is kept so a group can be reverted.
 */
class SystemSettings
{
    private const CACHE_KEY = 'system_settings.v1';

    /** @var array<string, array{value: mixed, encrypted: bool}>|null */
    private ?array $loaded = null;

    /**
     * Definitions: group => key => [type, default, secret?].
     *
     * @return array<string, array<string, array{type: string, default: mixed, secret?: bool}>>
     */
    public static function definitions(): array
    {
        return [
            'general' => [
                'general.app_name' => ['type' => 'string', 'default' => null],
                'general.logo_path' => ['type' => 'string', 'default' => null],
                'general.default_locale' => ['type' => 'string', 'default' => null],
                'general.timezone' => ['type' => 'string', 'default' => null],
                'general.invitations_enabled' => ['type' => 'bool', 'default' => true],
                'general.password_link_expiry' => ['type' => 'int', 'default' => null],
                'general.invitation_expiry_hours' => ['type' => 'int', 'default' => 24],
                'general.maintenance_enabled' => ['type' => 'bool', 'default' => false],
                'general.maintenance_message' => ['type' => 'string', 'default' => null],
            ],
            'mail' => [
                'mail.enabled' => ['type' => 'bool', 'default' => false],
                'mail.host' => ['type' => 'string', 'default' => null],
                'mail.port' => ['type' => 'int', 'default' => 587],
                'mail.encryption' => ['type' => 'string', 'default' => 'tls'],
                'mail.username' => ['type' => 'string', 'default' => null],
                'mail.password' => ['type' => 'string', 'default' => null, 'secret' => true],
                'mail.from_address' => ['type' => 'string', 'default' => null],
                'mail.from_name' => ['type' => 'string', 'default' => null],
            ],
            // FreeDev AI runtime settings; defaults from config/ai.php (AISettings).
            'ai' => [
                'ai.provider' => ['type' => 'string', 'default' => config('ai.provider')],
                'ai.models' => ['type' => 'string', 'default' => config('ai.models')],
                'ai.default_model' => ['type' => 'string', 'default' => config('ai.model')],
                'ai.timeout' => ['type' => 'int', 'default' => config('ai.timeout')],
                'ai.context_length' => ['type' => 'int', 'default' => config('ai.context_length')],
                'ai.max_output' => ['type' => 'int', 'default' => config('ai.max_tokens')],
                'ai.daily_user_limit' => ['type' => 'int', 'default' => config('ai.daily_user_limit')],
                'ai.max_concurrent' => ['type' => 'int', 'default' => config('ai.max_concurrent')],
                'ai.retention_days' => ['type' => 'int', 'default' => config('ai.retention_days')],
                'ai.system_prompt' => ['type' => 'string', 'default' => null],
            ],
            // Communication technical settings; defaults from config/communication.php (CommunicationSettings).
            'communication' => [
                'communication.attachment_max_kb' => ['type' => 'int', 'default' => config('communication.attachments.max_kb')],
                'communication.attachment_max_files' => ['type' => 'int', 'default' => config('communication.attachments.max_files')],
                'communication.retention_days' => ['type' => 'int', 'default' => config('communication.messages.retention_days')],
                'communication.edit_window_minutes' => ['type' => 'int', 'default' => config('communication.messages.edit_window_minutes')],
                'communication.presence_enabled' => ['type' => 'bool', 'default' => true],
            ],
        ];
    }

    /**
     * Validation rules for a group (secrets are optional: blank keeps the stored value).
     *
     * @return array<string, mixed>
     */
    public static function rules(string $group): array
    {
        return match ($group) {
            'general' => [
                'general.app_name' => ['nullable', 'string', 'max:60'],
                'general.default_locale' => ['nullable', Rule::enum(Locale::class)],
                'general.timezone' => ['nullable', 'timezone:all'],
                'general.invitations_enabled' => ['boolean'],
                'general.password_link_expiry' => ['nullable', 'integer', 'between:15,10080'],
                'general.invitation_expiry_hours' => ['nullable', 'integer', 'between:1,168'],
                'general.maintenance_enabled' => ['boolean'],
                'general.maintenance_message' => ['nullable', 'string', 'max:500'],
            ],
            'mail' => [
                'mail.enabled' => ['boolean'],
                'mail.host' => ['required_if:mail.enabled,true', 'nullable', 'string', 'max:255', 'regex:/^[A-Za-z0-9.-]+$/'],
                'mail.port' => ['required_if:mail.enabled,true', 'nullable', 'integer', Rule::in(HostGuard::SMTP_PORTS)],
                'mail.encryption' => ['required', Rule::in(['tls', 'ssl', 'none'])],
                'mail.username' => ['nullable', 'string', 'max:255'],
                'mail.password' => ['nullable', 'string', 'max:255'],
                'mail.from_address' => ['required_if:mail.enabled,true', 'nullable', 'email', 'max:255'],
                'mail.from_name' => ['nullable', 'string', 'max:120'],
            ],
            'ai' => [
                'ai.provider' => ['required', Rule::in(AIProviderManager::names())],
                'ai.models' => ['required', 'array', 'min:1', 'max:20'],
                'ai.models.*' => ['required', 'string', 'max:100', 'regex:/^[A-Za-z0-9._:\/-]+$/', 'distinct'],
                'ai.default_model' => ['required', 'string', 'in_array:ai.models.*'],
                'ai.timeout' => ['required', 'integer', 'between:30,'.config('ai.max_timeout')],
                'ai.context_length' => ['required', 'integer', 'between:512,32768'],
                'ai.max_output' => ['required', 'integer', 'between:32,4096', 'lt:ai.context_length'],
                'ai.daily_user_limit' => ['required', 'integer', 'between:0,1000'],
                'ai.max_concurrent' => ['required', 'integer', 'between:1,8'],
                'ai.retention_days' => ['required', 'integer', 'between:0,3650'],
                'ai.system_prompt' => ['nullable', 'string', 'max:6000'],
            ],
            'communication' => [
                // Livewire's temporary upload limit (12 MB by default) caps larger values.
                'communication.attachment_max_kb' => ['required', 'integer', 'between:100,12288'],
                'communication.attachment_max_files' => ['required', 'integer', 'between:0,10'],
                'communication.retention_days' => ['required', 'integer', 'between:0,3650'],
                'communication.edit_window_minutes' => ['required', 'integer', 'between:0,10080'],
                'communication.presence_enabled' => ['boolean'],
            ],
        };
    }

    public function get(string $key, mixed $default = null): mixed
    {
        $definition = $this->definition($key);
        $row = $this->load()[$key] ?? null;

        if ($row === null || $row['value'] === null) {
            return $default ?? $definition['default'];
        }

        try {
            $raw = $row['encrypted'] ? Crypt::decryptString($row['value']) : $row['value'];
        } catch (DecryptException) {
            // APP_KEY changed: the secret must be re-entered; never break the request.
            report(new \RuntimeException("System setting [{$key}] could not be decrypted."));

            return $default ?? $definition['default'];
        }

        return match ($definition['type']) {
            'bool' => (bool) $raw,
            'int' => (int) $raw,
            default => $raw,
        };
    }

    public function has(string $key): bool
    {
        return ($this->load()[$key]['value'] ?? null) !== null;
    }

    /**
     * Group values for forms. Secret values are replaced by a boolean "is set".
     *
     * @return array<string, mixed>
     */
    public function values(string $group): array
    {
        $values = [];

        foreach (self::definitions()[$group] as $key => $definition) {
            $values[$key] = ($definition['secret'] ?? false) ? $this->has($key) : $this->get($key);
        }

        return $values;
    }

    /**
     * Saves validated values. Null secrets keep the stored value.
     *
     * @param  array<string, mixed>  $values
     * @return array<string, array{from: mixed, to: mixed}> masked changes
     */
    public function update(string $group, array $values, ?User $actor): array
    {
        $before = $this->values($group);

        DB::transaction(function () use ($group, $values, $actor) {
            foreach (self::definitions()[$group] as $key => $definition) {
                if (! array_key_exists($key, $values)) {
                    continue;
                }

                $secret = $definition['secret'] ?? false;
                $value = $values[$key];

                if ($secret && ($value === null || $value === '')) {
                    continue;
                }

                $stored = match (true) {
                    $value === null || $value === '' => null,
                    $definition['type'] === 'bool' => $value ? '1' : '0',
                    default => (string) $value,
                };

                $row = SystemSetting::firstOrNew(['key' => $key]);
                $row->fill([
                    'previous_value' => $row->value,
                    'value' => $stored !== null && $secret ? Crypt::encryptString($stored) : $stored,
                    'is_encrypted' => $secret,
                    'updated_by' => $actor?->id,
                ])->save();
            }
        });

        $this->flush();

        return AuditLogger::diff($before, $this->values($group));
    }

    /**
     * Restores the previous value of every key in the group.
     *
     * @return array<string, array{from: mixed, to: mixed}>
     */
    public function revert(string $group, ?User $actor): array
    {
        $before = $this->values($group);

        DB::transaction(function () use ($group, $actor) {
            SystemSetting::whereIn('key', array_keys(self::definitions()[$group]))->lockForUpdate()->get()
                ->each(fn (SystemSetting $row) => $row->forceFill([
                    'value' => $row->previous_value,
                    'previous_value' => $row->value,
                    'updated_by' => $actor?->id,
                ])->save());
        });

        $this->flush();

        return AuditLogger::diff($before, $this->values($group));
    }

    public function canRevert(string $group): bool
    {
        return SystemSetting::whereIn('key', array_keys(self::definitions()[$group]))
            ->where(fn ($q) => $q->whereColumn('value', '!=', 'previous_value')
                ->orWhere(fn ($q) => $q->whereNull('value')->whereNotNull('previous_value'))
                ->orWhere(fn ($q) => $q->whereNotNull('value')->whereNull('previous_value')))
            ->exists();
    }

    /**
     * Forgets the values loaded by this process so the next read uses the shared cache/database.
     * Long-running queue workers call it before sending mail, to use settings saved since they booted.
     */
    public function refresh(): void
    {
        $this->loaded = null;
    }

    public function flush(): void
    {
        $this->loaded = null;
        Cache::forget(self::CACHE_KEY);

        // Queue workers apply settings at boot (e.g. SMTP for queued e-mails):
        // ask them to restart after their current job so changes take effect.
        rescue(fn () => Artisan::call('queue:restart'), report: false);
    }

    /**
     * @return array<string, array{value: mixed, encrypted: bool}>
     */
    private function load(): array
    {
        if ($this->loaded !== null) {
            return $this->loaded;
        }

        try {
            return $this->loaded = Cache::rememberForever(self::CACHE_KEY, fn () => SystemSetting::all(['key', 'value', 'is_encrypted'])
                ->mapWithKeys(fn ($s) => [$s->key => ['value' => $s->value, 'encrypted' => $s->is_encrypted]])
                ->all());
        } catch (Throwable) {
            // Table not migrated yet or cache/database unavailable: fall back to .env configuration.
            return $this->loaded = [];
        }
    }

    /**
     * @return array{type: string, default: mixed, secret?: bool}
     */
    private function definition(string $key): array
    {
        foreach (self::definitions() as $keys) {
            if (isset($keys[$key])) {
                return $keys[$key];
            }
        }

        throw new \InvalidArgumentException("Unknown setting [{$key}].");
    }
}
