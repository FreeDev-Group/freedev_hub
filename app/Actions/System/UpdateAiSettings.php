<?php

namespace App\Actions\System;

use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\SystemSettings;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/**
 * Saves System → Artificial Intelligence settings. The provider endpoint is
 * not a setting: it stays server-controlled in config/ai.php.
 */
class UpdateAiSettings
{
    public function __construct(protected SystemSettings $settings, protected AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $input  keys like ai.timeout; ai.models is a list
     */
    public function handle(User $actor, array $input): void
    {
        $nested = [];
        foreach ($input as $key => $value) {
            $nested[Str::after($key, 'ai.')] = is_string($value) ? trim($value) : $value;
        }
        $nested['models'] = array_values(array_unique(array_filter(array_map('trim', (array) ($nested['models'] ?? [])))));

        $data = Validator::make(['ai' => $nested], SystemSettings::rules('ai'), [], [
            'ai.models' => __('available models'),
            'ai.default_model' => __('default model'),
            'ai.timeout' => __('request timeout'),
            'ai.context_length' => __('maximum context length'),
            'ai.max_output' => __('maximum output tokens'),
            'ai.daily_user_limit' => __('daily requests per user'),
            'ai.max_concurrent' => __('maximum concurrent generations'),
            'ai.retention_days' => __('conversation retention'),
            'ai.system_prompt' => __('system prompt'),
        ])->validate()['ai'];

        $changes = $this->settings->update('ai', [
            'ai.provider' => $data['provider'],
            'ai.models' => implode(',', $data['models']),
            'ai.default_model' => $data['default_model'],
            'ai.timeout' => $data['timeout'],
            'ai.context_length' => $data['context_length'],
            'ai.max_output' => $data['max_output'],
            'ai.daily_user_limit' => $data['daily_user_limit'],
            'ai.max_concurrent' => $data['max_concurrent'],
            'ai.retention_days' => $data['retention_days'],
            'ai.system_prompt' => filled($data['system_prompt'] ?? null) ? $data['system_prompt'] : null,
        ], $actor);

        if ($changes !== []) {
            if (isset($changes['ai.system_prompt'])) {
                $changes['ai.system_prompt'] = array_map(fn ($v) => $v === null ? null : Str::limit((string) $v, 120), $changes['ai.system_prompt']);
            }

            $this->audit->record('settings.ai_updated', null, ['changes' => $changes], $actor);
        }
    }
}
