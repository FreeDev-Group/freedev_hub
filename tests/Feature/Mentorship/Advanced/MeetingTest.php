<?php

namespace Tests\Feature\Mentorship\Advanced;

use App\Actions\Meetings\CancelMeeting;
use App\Actions\Meetings\CompleteMeeting;
use App\Actions\Meetings\PublishMeetingReport;
use App\Actions\Meetings\SaveActionItem;
use App\Actions\Meetings\SaveMeetingReport;
use App\Actions\Meetings\SavePrivateNote;
use App\Actions\Meetings\ScheduleMeeting;
use App\Actions\Meetings\SendActionItemReminders;
use App\Actions\Meetings\SendMeetingReminders;
use App\Actions\Meetings\UpdateActionItemStatus;
use App\Enums\ActionItemStatus;
use App\Enums\MeetingStatus;
use App\Enums\NotificationType;
use App\Livewire\Meetings\Index;
use App\Livewire\Meetings\Show;
use App\Models\Meeting;
use App\Models\MeetingPrivateNote;
use App\Models\User;
use App\Services\CalendarEvents;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;
use Tests\TestCase;

class MeetingTest extends TestCase
{
    use MentorshipTestHelpers, RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->setUpMentorship();
    }

    private function schedule(array $overrides = [], ?User $organizer = null, ?Meeting $meeting = null): Meeting
    {
        return app(ScheduleMeeting::class)->handle($organizer ?? $this->mentor, $meeting, $overrides + [
            'type' => 'one_on_one', 'title' => 'Weekly check-in',
            'starts_at' => $this->local('+2 days', '10:00'), 'ends_at' => $this->local('+2 days', '11:00'),
            'participant_ids' => [$this->mentee->id],
        ]);
    }

    /** Moves a meeting into the past so it can be completed and reported. */
    private function held(Meeting $meeting): Meeting
    {
        $meeting->forceFill(['starts_at' => now()->subHours(2), 'ends_at' => now()->subHour()])->save();

        return app(CompleteMeeting::class)->handle($this->mentor, $meeting->fresh(), [$this->mentee->id => 'attended']);
    }

    public function test_mentor_schedules_a_meeting_and_participants_are_notified(): void
    {
        $meeting = $this->schedule();

        $this->assertSame(MeetingStatus::Scheduled, $meeting->status);
        $this->assertSame([$this->mentee->id], $meeting->participants()->pluck('users.id')->all());
        $this->assertContains(NotificationType::MeetingScheduled->value, $this->kinds($this->mentee));
        $this->assertNotContains(NotificationType::MeetingScheduled->value, $this->kinds($this->mentor), 'the actor is not notified');
        $this->assertDatabaseHas('meeting_changes', ['meeting_id' => $meeting->id, 'kind' => 'created']);
        $this->assertDatabaseHas('audit_logs', ['action' => 'meeting.created']);
    }

    public function test_times_are_entered_in_the_organizer_time_zone(): void
    {
        $this->mentor->update(['timezone' => 'Africa/Kinshasa']); // UTC+1
        $meeting = $this->schedule(['starts_at' => $this->local('+2 days', '10:00'), 'ends_at' => $this->local('+2 days', '11:00')]);

        $this->assertSame('09:00', $meeting->starts_at->copy()->setTimezone(config('app.timezone'))->format('H:i'));
        $this->assertSame('Africa/Kinshasa', $meeting->timezone);
    }

    public function test_scheduling_conflicts_are_refused_for_organizer_and_participants(): void
    {
        $this->schedule();
        $other = User::factory()->mentee()->create();
        $this->pair($this->mentor, $other);

        try {
            $this->schedule(['participant_ids' => [$other->id], 'starts_at' => $this->local('+2 days', '10:30'), 'ends_at' => $this->local('+2 days', '11:30')]);
            $this->fail('Overlap accepted');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('starts_at', $e->errors());
        }

        // Back-to-back meetings do not conflict.
        $this->schedule(['participant_ids' => [$other->id], 'starts_at' => $this->local('+2 days', '11:00'), 'ends_at' => $this->local('+2 days', '12:00')]);
        $this->assertSame(2, Meeting::count());
    }

    public function test_cancelled_meetings_free_the_slot(): void
    {
        $meeting = $this->schedule();
        app(CancelMeeting::class)->handle($this->mentor, $meeting, 'Mentor unavailable');

        $this->assertSame(MeetingStatus::Cancelled, $meeting->fresh()->status);
        $this->assertContains(NotificationType::MeetingScheduled->value, $this->kinds($this->mentee));
        $this->schedule();
        $this->assertSame(2, Meeting::count());
    }

    public function test_invalid_schedules_are_rejected(): void
    {
        $cases = [
            ['starts_at' => $this->local('-1 day'), 'ends_at' => $this->local('-1 day', '11:00')],
            ['ends_at' => $this->local('+2 days', '10:05')],
            ['ends_at' => $this->local('+3 days', '10:00')],
            ['participant_ids' => [User::factory()->mentee()->create()->id]], // not one of the mentor's mentees
            ['participant_ids' => [$this->mentee->id, $this->admin->id]], // one-on-one with two people
            ['meeting_url' => 'javascript:alert(1)'],
        ];

        foreach ($cases as $i => $case) {
            try {
                $this->schedule($case);
                $this->fail("Case {$i} accepted");
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
        $this->assertSame(0, Meeting::count());
    }

    public function test_rescheduling_keeps_history_and_notifies(): void
    {
        $meeting = $this->schedule();
        $this->schedule(['starts_at' => $this->local('+3 days', '14:00'), 'ends_at' => $this->local('+3 days', '15:00'), 'reason' => 'Clash'], meeting: $meeting);

        $meeting->refresh();
        $this->assertSame(MeetingStatus::Rescheduled, $meeting->status);
        $this->assertSame(1, $meeting->reschedule_count);
        $change = $meeting->changes()->where('kind', 'rescheduled')->first();
        $this->assertNotNull($change->previous_starts_at);
        $this->assertSame('Clash', $change->reason);
        $this->assertSame(2, $this->mentee->notifications()->where('data->kind', NotificationType::MeetingScheduled->value)->count());
    }

    public function test_reminders_are_sent_once_per_window(): void
    {
        $meeting = $this->schedule();
        $this->travelTo($meeting->starts_at->copy()->subMinutes(50));

        app(SendMeetingReminders::class)->handle();
        app(SendMeetingReminders::class)->handle();

        $reminders = fn (User $u) => $u->notifications()->where('data->kind', NotificationType::MeetingReminder->value)->count();
        $this->assertSame(1, $reminders($this->mentee), 'one reminder for the 60-minute window, even after two runs');
        $this->assertSame(1, $reminders($this->mentor), 'the organizer is reminded too');
    }

    public function test_group_meeting_can_include_several_mentees(): void
    {
        $second = User::factory()->mentee()->create();
        $this->pair($this->mentor, $second);
        $meeting = $this->schedule(['type' => 'group', 'participant_ids' => [$this->mentee->id, $second->id]]);

        $this->assertCount(2, $meeting->participants);
        $this->assertTrue($second->notifications()->where('data->kind', NotificationType::MeetingScheduled->value)->exists());
    }

    public function test_meeting_access_is_limited_to_participants_and_monitoring(): void
    {
        $meeting = $this->schedule();
        $outsider = User::factory()->mentee()->create();
        $otherMentor = User::factory()->mentor()->create();

        $this->assertTrue($this->mentee->can('view', $meeting));
        $this->assertTrue($this->admin->can('view', $meeting));
        $this->assertFalse($outsider->can('view', $meeting));
        $this->assertFalse($otherMentor->can('view', $meeting));
        $this->assertFalse($this->mentee->can('update', $meeting));
        $this->assertFalse($this->mentee->can('create', Meeting::class));

        $this->actingAs($outsider)->get(route('meetings.show', $meeting))->assertForbidden();
        $this->actingAs($this->mentee)->get(route('meetings.show', $meeting))->assertOk()->assertSee('Weekly check-in');
    }

    public function test_reports_and_private_notes_visibility(): void
    {
        $meeting = $this->held($this->schedule());
        $report = app(SaveMeetingReport::class)->handle($this->mentor, $meeting, ['summary' => 'Discussed the API project']);
        app(SavePrivateNote::class)->handle($this->mentor, $meeting, 'CONFIDENTIAL-MENTOR-NOTE');

        $this->assertNotSame('CONFIDENTIAL-MENTOR-NOTE', DB::table('meeting_private_notes')->value('body'), 'stored encrypted');
        $this->assertFalse($this->mentee->can('viewReport', $meeting->fresh()), 'drafts are visible to the organizer only');

        app(PublishMeetingReport::class)->handle($this->mentor, $report);
        $this->assertContains(NotificationType::MeetingReport->value, $this->kinds($this->mentee));
        $this->assertTrue($this->mentee->can('viewReport', $meeting->fresh()));

        $this->actingAs($this->mentee)->get(route('meetings.show', $meeting))->assertOk()
            ->assertSee('Discussed the API project')->assertDontSee('CONFIDENTIAL-MENTOR-NOTE');
        $this->actingAs($this->admin)->get(route('meetings.show', $meeting))->assertOk()
            ->assertSee('Discussed the API project')->assertDontSee('CONFIDENTIAL-MENTOR-NOTE');
        $this->actingAs($this->mentor)->get(route('meetings.show', $meeting))->assertOk()->assertSee('CONFIDENTIAL-MENTOR-NOTE');

        $this->assertFalse($this->mentee->can('writePrivateNote', $meeting));
        $this->assertArrayNotHasKey('body', MeetingPrivateNote::first()->toArray());
    }

    public function test_mentee_cannot_write_reports_or_private_notes_via_livewire(): void
    {
        $meeting = $this->held($this->schedule());

        Livewire::actingAs($this->mentee)->test(Show::class, ['meeting' => $meeting])
            ->set('privateNote', 'x')->call('savePrivateNote')->assertForbidden();
        Livewire::actingAs($this->mentee)->test(Show::class, ['meeting' => $meeting])
            ->set('report.summary', 'x')->call('saveReport')->assertForbidden();
    }

    public function test_action_items_assignment_status_and_overdue_reminders(): void
    {
        $meeting = $this->held($this->schedule());
        $report = app(SaveMeetingReport::class)->handle($this->mentor, $meeting, ['summary' => 'ok']);
        $item = app(SaveActionItem::class)->handle($this->mentor, $meeting, [
            'title' => 'Write tests for the API', 'assignee_id' => $this->mentee->id, 'due_on' => today()->addDays(2)->toDateString(),
        ]);
        $this->assertNotContains(NotificationType::ActionItemAssigned->value, $this->kinds($this->mentee), 'no notification while the report is a draft');

        app(PublishMeetingReport::class)->handle($this->mentor, $report);
        $this->assertContains(NotificationType::ActionItemAssigned->value, $this->kinds($this->mentee));

        // Only attendees can be responsible.
        $this->expectValidation(fn () => app(SaveActionItem::class)->handle($this->mentor, $meeting, ['title' => 'x', 'assignee_id' => $this->admin->id]));

        $this->travelTo(today()->addDays(4)->setTime(8, 15));
        $this->assertTrue($item->fresh()->isOverdue());
        app(SendActionItemReminders::class)->handle();
        app(SendActionItemReminders::class)->handle();
        $this->assertSame(1, $this->mentee->notifications()->where('data->kind', NotificationType::Overdue->value)->count());

        $this->assertTrue($this->mentee->can('updateStatus', $item));
        app(UpdateActionItemStatus::class)->handle($this->mentee, $item, ActionItemStatus::Completed);
        $this->assertSame(ActionItemStatus::Completed, $item->fresh()->status);
        $this->assertNotNull($item->fresh()->completed_at);
        $this->assertFalse(User::factory()->mentee()->create()->can('updateStatus', $item));
    }

    public function test_meetings_appear_in_calendar_and_cancelled_ones_do_not(): void
    {
        $meeting = $this->schedule();
        $events = fn () => app(CalendarEvents::class)->between($this->mentee, CarbonImmutable::today(), CarbonImmutable::today()->addDays(7));

        $this->assertTrue($events()->contains(fn ($e) => $e['type'] === 'meeting' && $e['title'] === 'Weekly check-in'));

        app(CancelMeeting::class)->handle($this->mentor, $meeting, 'No longer needed');
        $this->assertFalse($events()->contains(fn ($e) => $e['type'] === 'meeting'));
    }

    public function test_index_page_lists_own_meetings_only(): void
    {
        $this->schedule(['title' => 'Visible meeting']);
        $otherMentor = User::factory()->mentor()->create();
        $otherMentee = User::factory()->mentee()->create();
        $this->pair($otherMentor, $otherMentee);
        $this->schedule(['title' => 'Hidden meeting', 'participant_ids' => [$otherMentee->id]], $otherMentor);

        Livewire::actingAs($this->mentee)->test(Index::class)->assertSee('Visible meeting')->assertDontSee('Hidden meeting');
        $this->actingAs($this->mentor)->get(route('meetings.index'))->assertOk()->assertSee('Visible meeting')->assertDontSee('Hidden meeting');
    }

    private function expectValidation(callable $fn): void
    {
        try {
            $fn();
            $this->fail('Validation expected');
        } catch (ValidationException) {
            $this->addToAssertionCount(1);
        }
    }
}
