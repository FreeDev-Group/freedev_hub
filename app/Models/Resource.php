<?php

namespace App\Models;

use App\Enums\ResourceStatus;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable([
    'resource_category_id', 'title', 'description', 'icon', 'url', 'file_disk', 'file_path', 'file_name',
    'file_mime', 'file_size', 'access_instructions', 'status', 'published_at', 'created_by', 'updated_by',
])]
class Resource extends Model
{
    public const VISIBILITY_ROLE = 'role';

    public const VISIBILITY_COHORT = 'cohort';

    protected function casts(): array
    {
        return ['status' => ResourceStatus::class, 'published_at' => 'datetime', 'file_size' => 'integer'];
    }

    /** @return BelongsTo<ResourceCategory, $this> */
    public function category(): BelongsTo
    {
        return $this->belongsTo(ResourceCategory::class, 'resource_category_id');
    }

    /** @return HasMany<ResourceVisibility, $this> */
    public function visibilities(): HasMany
    {
        return $this->hasMany(ResourceVisibility::class);
    }

    public function hasFile(): bool
    {
        return $this->file_path !== null;
    }

    /**
     * @return list<string>
     */
    public function visibilityValues(string $type): array
    {
        return $this->visibilities->where('type', $type)->pluck('value')->values()->all();
    }

    /**
     * Published resources the user may see: each visibility type with rules
     * (roles, cohorts) must match; a type without rules does not restrict.
     *
     * @param  Builder<resource>  $query
     */
    public function scopeVisibleTo(Builder $query, User $user): void
    {
        $role = $user->primaryRole()?->value ?? '';
        $cohort = (string) ($user->cohort_id ?? '');

        $query->where('status', ResourceStatus::Published);

        foreach ([self::VISIBILITY_ROLE => $role, self::VISIBILITY_COHORT => $cohort] as $type => $value) {
            $query->where(fn (Builder $q) => $q
                ->whereDoesntHave('visibilities', fn ($v) => $v->where('type', $type))
                ->orWhereHas('visibilities', fn ($v) => $v->where('type', $type)->where('value', $value)));
        }
    }

    public function isVisibleTo(User $user): bool
    {
        return self::whereKey($this->id)->visibleTo($user)->exists();
    }
}
