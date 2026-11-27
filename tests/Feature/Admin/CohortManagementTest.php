<?php

namespace Tests\Feature\Admin;

use App\Enums\CohortStatus;
use App\Livewire\Admin\Cohorts\Index;
use App\Models\Cohort;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class CohortManagementTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_admins_can_access_cohorts(): void
    {
        $this->actingAs(User::factory()->admin()->create())->get(route('admin.cohorts.index'))->assertOk();
        $this->actingAs(User::factory()->mentor()->create())->get(route('admin.cohorts.index'))->assertForbidden();
        $this->actingAs(User::factory()->mentee()->create())->get(route('admin.cohorts.index'))->assertForbidden();
    }

    public function test_admin_creates_and_updates_cohort(): void
    {
        $admin = User::factory()->admin()->create();

        Livewire::actingAs($admin)->test(Index::class)
            ->call('create')
            ->set('name', 'Winter 2027')
            ->set('starts_on', '2027-01-04')
            ->set('ends_on', '2027-06-25')
            ->set('cohortStatus', 'planned')
            ->call('save')
            ->assertHasNoErrors();

        $cohort = Cohort::where('name', 'Winter 2027')->firstOrFail();
        $this->assertSame(CohortStatus::Planned, $cohort->status);

        Livewire::actingAs($admin)->test(Index::class)
            ->call('edit', $cohort->id)
            ->set('cohortStatus', 'active')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(CohortStatus::Active, $cohort->fresh()->status);
    }

    public function test_cohort_validation(): void
    {
        $existing = Cohort::factory()->create();

        Livewire::actingAs(User::factory()->admin()->create())->test(Index::class)
            ->call('create')
            ->set('name', $existing->name)
            ->set('starts_on', '2027-06-01')
            ->set('ends_on', '2027-01-01')
            ->call('save')
            ->assertHasErrors(['name', 'ends_on']);
    }

    public function test_only_empty_cohorts_can_be_deleted(): void
    {
        $admin = User::factory()->admin()->create();
        $empty = Cohort::factory()->create();
        $used = Cohort::factory()->create();
        User::factory()->mentee()->create(['cohort_id' => $used->id]);

        Livewire::actingAs($admin)->test(Index::class)
            ->call('confirmDelete', $used->id)->call('delete')->assertHasErrors('cohort');
        Livewire::actingAs($admin)->test(Index::class)
            ->call('confirmDelete', $empty->id)->call('delete')->assertHasNoErrors();

        $this->assertModelExists($used);
        $this->assertModelMissing($empty);
    }
}
