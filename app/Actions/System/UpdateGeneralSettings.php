<?php

namespace App\Actions\System;

use App\Models\User;
use App\Services\System\AuditLogger;
use App\Services\System\SystemSettings;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;

class UpdateGeneralSettings
{
    public function __construct(protected SystemSettings $settings, protected AuditLogger $audit) {}

    /**
     * @param  array<string, mixed>  $input  keys like general.app_name
     */
    public function handle(User $actor, array $input, ?UploadedFile $logo = null, bool $removeLogo = false): void
    {
        $data = Validator::make(['general' => self::unflatten($input), 'logo' => $logo], [
            ...collect(SystemSettings::rules('general'))->all(),
            'logo' => ['nullable', 'image', 'mimes:png,jpg,jpeg,webp', 'max:1024', 'dimensions:max_width=1024,max_height=1024'],
        ], [], ['general.app_name' => __('application name'), 'general.timezone' => __('timezone')])->validate();

        $values = collect(SystemSettings::definitions()['general'])->keys()
            ->reject(fn ($key) => $key === 'general.logo_path')
            ->mapWithKeys(fn ($key) => [$key => data_get($data, $key)])
            ->all();

        $oldLogo = $this->settings->get('general.logo_path');

        if ($logo) {
            $values['general.logo_path'] = $logo->store('branding', 'local');
        } elseif ($removeLogo) {
            $values['general.logo_path'] = null;
        }

        $changes = $this->settings->update('general', $values, $actor);

        // The previous file is kept while it can still be restored by a revert.
        if (($logo || $removeLogo) && $oldLogo) {
            $this->pruneLogos([$oldLogo, $values['general.logo_path'] ?? null]);
        }

        if ($changes !== []) {
            $this->audit->record('settings.general_updated', null, ['changes' => $changes], $actor);
        }
    }

    /**
     * Deletes logo files that are neither current nor restorable.
     *
     * @param  list<?string>  $keep
     */
    private function pruneLogos(array $keep): void
    {
        foreach (Storage::disk('local')->files('branding') as $file) {
            if (! in_array($file, $keep, true)) {
                Storage::disk('local')->delete($file);
            }
        }
    }

    /**
     * @param  array<string, mixed>  $input
     * @return array<string, mixed>
     */
    public static function unflatten(array $input): array
    {
        $out = [];
        foreach ($input as $key => $value) {
            $out[str_replace('general.', '', $key)] = $value;
        }

        return $out;
    }
}
