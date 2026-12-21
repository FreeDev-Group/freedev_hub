<?php

namespace App\Actions\Communication;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\SystemSettings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;

/** Technical limits (super administrators). Changes no message and grants no message access. */
class UpdateCommunicationSettings
{
    public function __construct(protected SystemSettings $settings, protected AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $values
     */
    public function handle(User $actor, array $values): void
    {
        Gate::forUser($actor)->authorize('manage', SystemSetting::class);

        // Validated under short keys (attachment_max_kb, …) so errors match the form fields.
        $short = fn (string $key) => Str::after($key, 'communication.');
        $input = collect($values)->mapWithKeys(fn ($v, $k) => [$short($k) => $v])->all();
        $rules = collect(SystemSettings::rules('communication'))->mapWithKeys(fn ($r, $k) => [$short($k) => $r])->all();

        $data = Validator::make($input, $rules, [], [
            'attachment_max_kb' => __('maximum file size'), 'attachment_max_files' => __('files per message'),
            'retention_days' => __('retention'), 'edit_window_minutes' => __('edit window'),
        ])->validate();

        $changes = $this->settings->update('communication', collect($data)->mapWithKeys(fn ($v, $k) => ['communication.'.$k => $v])->all(), $actor);

        if ($changes !== []) {
            $this->audit->record('system.communication_settings_updated', null, $changes, $actor);
        }
    }
}
