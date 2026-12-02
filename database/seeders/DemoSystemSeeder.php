<?php

namespace Database\Seeders;

use App\Enums\ResourceStatus;
use App\Enums\Role;
use App\Models\Resource;
use App\Models\ResourceCategory;
use App\Models\User;
use Illuminate\Database\Seeder;

/**
 * Local demo: a super administrator (two-factor setup required on first access)
 * and a few public documentation links.
 */
class DemoSystemSeeder extends Seeder
{
    public function run(): void
    {
        $super = User::firstOrCreate(['email' => 'superadmin@freedev.test'], [
            'name' => 'Sam Root', 'password' => 'password', 'locale' => 'en', 'is_active' => true, 'activated_at' => now(),
        ]);
        $super->syncRoles([Role::SuperAdmin->value]);

        $category = fn (string $name) => ResourceCategory::where('name', $name)->value('id');
        $resources = [
            ['Technical documentation', 'Laravel documentation', 'Official framework documentation.', 'https://laravel.com/docs', []],
            ['Technical documentation', 'Livewire documentation', 'Components, actions and testing.', 'https://livewire.laravel.com/docs', []],
            ['Learning resources', 'Tailwind CSS documentation', 'Utility classes and responsive design.', 'https://tailwindcss.com/docs', [Role::Mentee->value, Role::Mentor->value]],
            ['Development tools', 'GitHub Docs', 'Git, pull requests and GitHub Actions.', 'https://docs.github.com', []],
        ];

        foreach ($resources as [$cat, $title, $description, $url, $roles]) {
            $resource = Resource::create([
                'resource_category_id' => $category($cat), 'title' => $title, 'description' => $description, 'url' => $url,
                'status' => ResourceStatus::Published, 'published_at' => now(), 'created_by' => $super->id,
            ]);
            foreach ($roles as $role) {
                $resource->visibilities()->create(['type' => Resource::VISIBILITY_ROLE, 'value' => $role]);
            }
        }
    }
}
