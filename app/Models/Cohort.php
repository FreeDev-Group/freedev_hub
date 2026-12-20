<?php

namespace App\Models;

use App\Enums\CohortStatus;
use App\Enums\Role;
use Database\Factories\CohortFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'description', 'starts_on', 'ends_on', 'status'])]
class Cohort extends Model
{
    /** @use HasFactory<CohortFactory> */
    use HasFactory;

    protected function casts(): array
    {
        return [
            'starts_on' => 'date',
            'ends_on' => 'date',
            'status' => CohortStatus::class,
        ];
    }

    /**
     * @return HasMany<User, $this>
     */
    public function members(): HasMany
    {
        return $this->hasMany(User::class);
    }

    /** @return HasMany<CohortObjective, $this> */
    public function objectives(): HasMany
    {
        return $this->hasMany(CohortObjective::class);
    }

    /**
     * @return HasMany<User, $this>
     */
    public function mentees(): HasMany
    {
        return $this->members()->role(Role::Mentee->value);
    }
}
