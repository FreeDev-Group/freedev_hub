<?php

namespace Tests\Feature\Communication;

use App\Actions\Communication\AcknowledgeAnnouncement;
use App\Actions\Communication\PublishDueAnnouncements;
use App\Actions\Communication\SaveAnnouncement;
use App\Actions\Communication\WithdrawAnnouncement;
use App\Enums\NotificationType;
use App\Enums\ProjectRole;
use App\Livewire\Announcements\Index;
use App\Models\Announcement;
use App\Models\Cohort;
use App\Models\User;
use App\Services\Communication\AnnouncementAudiences;
use App\Support\UserTime;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class AnnouncementsTest extends TestCase
{
    use CommunicationTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpPeople();
    }

    private function publish(array $input = [], ?User $author = null): Announcement
    {
        return app(SaveAnnouncement::class)->handle($author ?? $this->admin, null, $input + [
            'title' => 'Platform maintenance', 'body' => 'Saturday **morning**.', 'audience' => 'everyone', 'priority' => 'normal',
        ]);
    }

    private function visible(User $user): array
    {
        return app(AnnouncementAudiences::class)->visibleTo($user)->pluck('title')->all();
    }

    public function test_only_publishers_create_announcements(): void
    {
        $this->expectException(AuthorizationException::class);
        $this->publish([], $this->mentor);
    }

    public function test_audiences(): void
    {
        $cohort = Cohort::factory()->create();
        $this->mentee->update(['cohort_id' => $cohort->id]);
        $otherMentee = User::factory()->mentee()->create();
        $project = $this->project([[$otherMentee, ProjectRole::Member]]);
        $superAdmin = User::factory()->superAdmin()->create();

        $this->publish(['title' => 'All']);
        $this->publish(['title' => 'Mentors', 'audience' => 'mentors']);
        $this->publish(['title' => 'Mentees', 'audience' => 'mentees']);
        $this->publish(['title' => 'Cohort', 'audience' => 'cohorts', 'target_ids' => [$cohort->id]]);
        $this->publish(['title' => 'Project', 'audience' => 'projects', 'target_ids' => [$project->id]]);
        $this->publish(['title' => 'Personal', 'audience' => 'users', 'target_ids' => [$otherMentee->id]]);

        $this->assertEqualsCanonicalizing(['All', 'Mentees', 'Cohort'], $this->visible($this->mentee));
        $this->assertEqualsCanonicalizing(['All', 'Mentors', 'Cohort'], $this->visible($this->mentor), 'mentors of cohort mentees');
        $this->assertEqualsCanonicalizing(['All', 'Mentees', 'Project', 'Personal'], $this->visible($otherMentee));
        $this->assertSame([], $this->visible($superAdmin), 'technical administrators are not an audience');
    }

    public function test_scheduling_and_expiration(): void
    {
        $this->publish(['title' => 'Later', 'publish_at' => UserTime::input(now()->addDay(), $this->admin)]);
        $this->publish(['title' => 'Soon over', 'expires_at' => UserTime::input(now()->addHour(), $this->admin)]);

        $this->assertSame(['Soon over'], $this->visible($this->mentee));

        $this->travel(2)->hours();
        $this->assertSame([], $this->visible($this->mentee));

        $this->travel(1)->days();
        $this->assertSame(['Later'], $this->visible($this->mentee));
    }

    public function test_expiration_must_follow_publication(): void
    {
        $this->expectException(ValidationException::class);
        $this->publish(['publish_at' => UserTime::input(now()->addDays(2), $this->admin), 'expires_at' => UserTime::input(now()->addDay(), $this->admin)]);
    }

    public function test_only_important_announcements_notify_once_when_published(): void
    {
        $this->publish(['title' => 'Routine']);
        $this->assertNotContains(NotificationType::Announcement->value, $this->kinds($this->mentee));

        $this->publish(['title' => 'Security update', 'priority' => 'critical', 'audience' => 'mentees']);
        $this->assertContains(NotificationType::Announcement->value, $this->kinds($this->mentee));
        $this->assertNotContains(NotificationType::Announcement->value, $this->kinds($this->mentor), 'not in the audience');

        $scheduled = $this->publish(['title' => 'Tomorrow', 'priority' => 'important', 'publish_at' => UserTime::input(now()->addDay(), $this->admin)]);
        $this->assertNull($scheduled->notified_at);
        $this->travel(25)->hours();
        app(PublishDueAnnouncements::class)->handle();
        app(PublishDueAnnouncements::class)->handle();

        $count = collect($this->kinds($this->mentor))->filter(fn ($k) => $k === NotificationType::Announcement->value)->count();
        $this->assertSame(1, $count);
    }

    public function test_acknowledgement_and_read_tracking(): void
    {
        $announcement = $this->publish(['requires_acknowledgement' => true]);

        Livewire::actingAs($this->mentee)->test(Index::class)->assertSee('Platform maintenance')->call('acknowledge', $announcement->id);

        $this->assertDatabaseHas('announcement_reads', ['announcement_id' => $announcement->id, 'user_id' => $this->mentee->id]);
        $this->assertNotNull($announcement->reads()->where('user_id', $this->mentee->id)->value('acknowledged_at'));

        Livewire::actingAs($this->admin)->test(Index::class)->assertSee('1 read')->assertSee('1 acknowledgement');
    }

    public function test_withdrawn_announcements_disappear_and_are_audited(): void
    {
        $announcement = $this->publish();
        app(WithdrawAnnouncement::class)->handle($this->admin, $announcement);

        $this->assertSame([], $this->visible($this->mentee));
        $this->assertDatabaseHas('audit_logs', ['action' => 'announcement.withdrawn', 'subject_id' => $announcement->id]);
        $this->assertDatabaseHas('audit_logs', ['action' => 'announcement.created', 'subject_id' => $announcement->id]);

        $this->expectException(AuthorizationException::class);
        app(AcknowledgeAnnouncement::class)->handle($this->mentee, $announcement->fresh()->forceFill(['requires_acknowledgement' => true]));
    }

    public function test_announcement_markdown_is_sanitized(): void
    {
        $announcement = $this->publish(['body' => '<script>alert(1)</script> **ok**']);

        $this->assertStringNotContainsString('<script', $announcement->html);
        $this->actingAs($this->mentee)->get(route('announcements.index'))->assertOk()->assertDontSee('<script>alert(1)</script>', false);
    }

    public function test_publisher_form(): void
    {
        $cohort = Cohort::factory()->create(['name' => 'Cohort Alpha']);

        Livewire::actingAs($this->admin)->test(Index::class)
            ->call('openForm')
            ->set('title', 'Cohort kickoff')->set('body', 'Welcome!')
            ->set('audience', 'cohorts')->assertSee('Cohort Alpha')
            ->set('target_ids', [(string) $cohort->id])
            ->set('priority', 'important')->set('is_pinned', true)
            ->call('save')->assertHasNoErrors();

        $this->assertDatabaseHas('announcements', ['title' => 'Cohort kickoff', 'audience' => 'cohorts', 'is_pinned' => true]);
        $this->assertDatabaseHas('announcement_targets', ['target_type' => 'cohort', 'target_id' => $cohort->id]);

        Livewire::actingAs($this->mentor)->test(Index::class)->call('openForm')->assertForbidden();
    }
}
