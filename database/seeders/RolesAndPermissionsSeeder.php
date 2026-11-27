<?php

namespace Database\Seeders;

use App\Enums\Permission as PermissionEnum;
use App\Enums\Role as RoleEnum;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Spatie\Permission\Models\Permission;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

/**
 * Idempotent: safe to run on every deployment.
 */
class RolesAndPermissionsSeeder extends Seeder
{
    public function run(): void
    {
        app(PermissionRegistrar::class)->forgetCachedPermissions();

        DB::transaction(function () {
            foreach (PermissionEnum::cases() as $permission) {
                Permission::findOrCreate($permission->value, 'web');
            }

            foreach (RoleEnum::cases() as $role) {
                Role::findOrCreate($role->value, 'web')->syncPermissions(
                    array_map(fn (PermissionEnum $p) => $p->value, $role->permissions()),
                );
            }
        });

        app(PermissionRegistrar::class)->forgetCachedPermissions();
    }
}
