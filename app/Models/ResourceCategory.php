<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[Fillable(['name', 'icon', 'description', 'position'])]
class ResourceCategory extends Model
{
    /**
     * Default library sections (seeded in every environment).
     */
    public const DEFAULTS = [
        ['Development tools', 'wrench-screwdriver'],
        ['Learning resources', 'academic-cap'],
        ['Internal services', 'server-stack'],
        ['Technical documentation', 'book-open'],
        ['Starter kits and project templates', 'rocket-launch'],
        ['AI tools and productivity', 'sparkles'],
        ['Career and professional opportunities', 'briefcase'],
    ];

    /** @return HasMany<resource, $this> */
    public function resources(): HasMany
    {
        return $this->hasMany(Resource::class);
    }
}
