<?php

namespace App\Actions\System;

use App\Enums\ResourceStatus;
use App\Enums\Role;
use App\Models\Cohort;
use App\Models\Resource;
use App\Models\ResourceCategory;
use App\Models\User;
use App\Services\System\AuditLogger;
use App\Support\Icons;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class SaveResource
{
    public const FILE_MIMES = 'pdf,zip,md,txt,png,jpg,jpeg,webp,docx,xlsx,pptx';

    public function __construct(protected AuditLogger $audit) {}

    /**
     * @param  array{resource_category_id?: mixed, title?: string, description?: ?string, icon?: ?string, url?: ?string, access_instructions?: ?string, status?: string, roles?: list<string>, cohorts?: list<int|string>}  $input
     */
    public function handle(User $actor, ?Resource $resource, array $input, ?UploadedFile $file = null, bool $removeFile = false): Resource
    {
        $data = Validator::make($input + ['file' => $file], [
            'resource_category_id' => ['required', 'integer', Rule::exists(ResourceCategory::class, 'id')],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:2000'],
            'icon' => ['nullable', 'string', 'max:60', 'regex:/^[a-z0-9-]+$/', fn ($attribute, $value, $fail) => Icons::exists((string) $value) || $fail(__('Unknown icon name.'))],
            'url' => ['nullable', 'url:http,https', 'max:2048'],
            'access_instructions' => ['nullable', 'string', 'max:2000'],
            'status' => ['required', Rule::enum(ResourceStatus::class)],
            'roles' => ['array'],
            'roles.*' => [Rule::enum(Role::class)],
            'cohorts' => ['array'],
            'cohorts.*' => ['integer', Rule::exists(Cohort::class, 'id')],
            'file' => ['nullable', 'file', 'max:20480', 'mimes:'.self::FILE_MIMES],
        ])->validate();

        $hasFile = $file || ($resource?->hasFile() && ! $removeFile);

        if (blank($data['url'] ?? null) && ! $hasFile) {
            throw ValidationException::withMessages(['url' => __('Provide an external URL or attach a file.')]);
        }

        $creating = $resource === null;
        $oldPath = $resource?->file_path;
        $newPath = $file?->store('resources', 'local');

        $resource = DB::transaction(function () use ($actor, $resource, $data, $file, $newPath, $removeFile) {
            $resource ??= new Resource(['created_by' => $actor->id]);
            $status = ResourceStatus::from($data['status']);

            $resource->fill([
                'resource_category_id' => $data['resource_category_id'],
                'title' => $data['title'],
                'description' => ($data['description'] ?? '') ?: null,
                'icon' => ($data['icon'] ?? '') ?: null,
                'url' => ($data['url'] ?? '') ?: null,
                'access_instructions' => ($data['access_instructions'] ?? '') ?: null,
                'status' => $status,
                'published_at' => $status === ResourceStatus::Published ? ($resource->published_at ?? now()) : $resource->published_at,
                'updated_by' => $actor->id,
            ]);

            if ($file) {
                $resource->fill(['file_disk' => 'local', 'file_path' => $newPath, 'file_name' => mb_substr($file->getClientOriginalName(), 0, 255), 'file_mime' => $file->getMimeType(), 'file_size' => $file->getSize()]);
            } elseif ($removeFile) {
                $resource->fill(['file_disk' => null, 'file_path' => null, 'file_name' => null, 'file_mime' => null, 'file_size' => null]);
            }

            $resource->save();

            $resource->visibilities()->delete();
            foreach (array_unique($data['roles'] ?? []) as $role) {
                $resource->visibilities()->create(['type' => Resource::VISIBILITY_ROLE, 'value' => $role]);
            }
            foreach (array_unique(array_map('strval', $data['cohorts'] ?? [])) as $cohort) {
                $resource->visibilities()->create(['type' => Resource::VISIBILITY_COHORT, 'value' => $cohort]);
            }

            return $resource;
        });

        if ($oldPath && ($file || $removeFile)) {
            Storage::disk('local')->delete($oldPath);
        }

        $this->audit->record($creating ? 'resources.created' : 'resources.updated', $resource, [
            'title' => $resource->title, 'status' => $resource->status->value,
            'roles' => $data['roles'] ?? [], 'cohorts' => $data['cohorts'] ?? [],
        ], $actor);

        return $resource;
    }
}
