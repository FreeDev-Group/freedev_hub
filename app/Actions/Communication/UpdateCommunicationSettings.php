<?php

namespace App\Actions\Communication;

use App\Models\SystemSetting;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\SystemSettings;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Validator;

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

        $data = Validator::make($values, SystemSettings::rules('communication'))->validate();
        $changes = $this->settings->update('communication', $data, $actor);

        if ($changes !== []) {
            $this->audit->record('system.communication_settings_updated', null, $changes, $actor);
        }
    }
}
