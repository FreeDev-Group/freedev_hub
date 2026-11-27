<?php

namespace Database\Seeders;

use App\Models\ResourceCategory;
use Illuminate\Database\Seeder;

/**
 * Default Resource Center sections. Idempotent; existing categories are left untouched.
 */
class ResourceCategorySeeder extends Seeder
{
    public function run(): void
    {
        if (ResourceCategory::exists()) {
            return;
        }

        foreach (ResourceCategory::DEFAULTS as $i => [$name, $icon]) {
            ResourceCategory::create(['name' => $name, 'icon' => $icon, 'position' => $i + 1]);
        }
    }
}
