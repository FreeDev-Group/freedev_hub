<?php

namespace Tests\Feature;

use App\Enums\Permission;
use App\Enums\Role;
use App\Models\User;
use Database\Seeders\RolesAndPermissionsSeeder;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Spatie\Permission\Models\Role as RoleModel;
use Tests\TestCase;

class RolesAndPermissionsTest extends TestCase
{
    use RefreshDatabase;

    public function test_seeder_is_idempotent(): void
    {
        $this->seed(RolesAndPermissionsSeeder::class);

        $this->assertSame(count(Role::cases()), RoleModel::count());
        $this->assertDatabaseCount('permissions', count(Permission::cases()));
    }

    public function test_roles_receive_their_permissions(): void
    {
        $admin = User::factory()->admin()->create();
        $mentor = User::factory()->mentor()->create();
        $mentee = User::factory()->mentee()->create();

        $this->assertTrue($admin->can(Permission::ManageUsers->value));
        $this->assertTrue($mentor->can(Permission::ReviewSubmissions->value));
        $this->assertTrue($mentee->can(Permission::SubmitWork->value));
    }

    public function test_mentees_cannot_review_or_evaluate(): void
    {
        $mentee = User::factory()->mentee()->create();

        $this->assertFalse($mentee->can(Permission::ReviewSubmissions->value));
        $this->assertFalse($mentee->can(Permission::EvaluateMentees->value));
        $this->assertFalse($mentee->can(Permission::ManageUsers->value));
    }

    public function test_mentors_cannot_administer_the_platform(): void
    {
        $mentor = User::factory()->mentor()->create();

        $this->assertFalse($mentor->can(Permission::ManageUsers->value));
        $this->assertFalse($mentor->can(Permission::ManageRoles->value));
    }

    public function test_primary_role_follows_precedence(): void
    {
        $user = User::factory()->mentee()->create();
        $user->assignRole(Role::Mentor->value);

        $this->assertSame(Role::Mentor, $user->fresh()->primaryRole());
        $this->assertNull(User::factory()->create()->primaryRole());
    }
}
