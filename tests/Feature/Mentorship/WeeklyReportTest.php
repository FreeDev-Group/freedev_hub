<?php

namespace Tests\Feature\Mentorship;

use App\Livewire\Mentees\Show;
use App\Livewire\Reports\Index;
use App\Models\Mentorship;
use App\Models\User;
use App\Models\WeeklyReport;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use Tests\TestCase;

class WeeklyReportTest extends TestCase
{
    use RefreshDatabase;

    public function test_only_mentees_access_the_reports_page(): void
    {
        $this->actingAs(User::factory()->mentee()->create())->get(route('reports.index'))->assertOk();
        $this->actingAs(User::factory()->mentor()->create())->get(route('reports.index'))->assertForbidden();
        $this->actingAs(User::factory()->admin()->create())->get(route('reports.index'))->assertForbidden();
    }

    public function test_mentee_submits_and_updates_one_report_per_week(): void
    {
        $mentee = User::factory()->mentee()->create();

        Livewire::actingAs($mentee)->test(Index::class)
            ->set('accomplishments', 'Built the login page.')
            ->set('blockers', 'Waiting on design review.')
            ->call('save')
            ->assertHasNoErrors();

        Livewire::actingAs($mentee)->test(Index::class)
            ->assertSet('accomplishments', 'Built the login page.')
            ->set('accomplishments', 'Built the login and reset pages.')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertSame(1, $mentee->weeklyReports()->count());
        $report = $mentee->weeklyReports()->first();
        $this->assertSame('Built the login and reset pages.', $report->accomplishments);
        $this->assertTrue($report->week_start->isSameDay(now()->startOfWeek(CarbonInterface::MONDAY)));
    }

    public function test_accomplishments_are_required(): void
    {
        Livewire::actingAs(User::factory()->mentee()->create())->test(Index::class)
            ->call('save')
            ->assertHasErrors('accomplishments');
    }

    public function test_reviewed_report_is_locked(): void
    {
        $mentorship = Mentorship::factory()->create();
        WeeklyReport::factory()->reviewedBy($mentorship->mentor)->create(['mentee_id' => $mentorship->mentee_id, 'accomplishments' => 'Original']);

        Livewire::actingAs($mentorship->mentee)->test(Index::class)
            ->set('accomplishments', 'Changed after review')
            ->call('save')
            ->assertHasErrors('accomplishments');

        $this->assertSame('Original', WeeklyReport::first()->accomplishments);
    }

    public function test_active_mentor_gives_feedback(): void
    {
        $mentorship = Mentorship::factory()->create();
        $report = WeeklyReport::factory()->create(['mentee_id' => $mentorship->mentee_id]);

        Livewire::actingAs($mentorship->mentor)->test(Show::class, ['mentee' => $mentorship->mentee])
            ->call('reviewReport', $report->id)
            ->call('saveFeedback')
            ->assertHasErrors('feedback')
            ->set('feedback', 'Nice work, add tests next week.')
            ->call('saveFeedback')
            ->assertHasNoErrors();

        $report->refresh();
        $this->assertTrue($report->isReviewed());
        $this->assertSame($mentorship->mentor_id, $report->reviewed_by);
    }

    public function test_mentee_and_admin_cannot_review_reports(): void
    {
        $mentorship = Mentorship::factory()->create();
        $report = WeeklyReport::factory()->create(['mentee_id' => $mentorship->mentee_id]);

        foreach ([$mentorship->mentee, User::factory()->admin()->create()] as $user) {
            Livewire::actingAs($user)->test(Show::class, ['mentee' => $mentorship->mentee])
                ->call('reviewReport', $report->id)
                ->assertForbidden();
        }

        $this->assertFalse($report->fresh()->isReviewed());
    }
}
