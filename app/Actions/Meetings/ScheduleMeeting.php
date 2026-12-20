<?php

namespace App\Actions\Meetings;

use App\Enums\MeetingStatus;
use App\Enums\MeetingType;
use App\Enums\Permission;
use App\Enums\Role;
use App\Models\Meeting;
use App\Models\User;
use App\Services\Mentorship\MentorshipScope;
use App\Services\Notifications\MentorshipNotifications;
use App\Services\System\AuditLogger;
use App\Support\UserTime;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * Creates or changes an upcoming meeting. Times are typed in the organizer's time zone; nobody
 * (organizer or participant) may be booked in two overlapping upcoming meetings. Changing the time
 * of a meeting reschedules it: the previous slot is kept in its history and everyone is told.
 */
class ScheduleMeeting
{
    /**
     * People an organizer may invite: administrators invite any active member of the organization;
     * mentors invite their active mentees, other mentors and administrators (never other mentors'
     * mentees).
     *
     * @return Builder<User>
     */
    public static function invitable(User $organizer): Builder
    {
        $query = User::active()->whereKeyNot($organizer->id)
            ->whereHas('roles', fn ($q) => $q->whereIn('name', [Role::Admin->value, Role::Mentor->value, Role::Mentee->value]));

        if ($organizer->can(Permission::MonitorMentorship->value)) {
            return $query;
        }

        $mentees = app(MentorshipScope::class)->activeMenteeIdsQuery($organizer);

        return $query->where(fn ($q) => $q->whereIn('id', $mentees)
            ->orWhereHas('roles', fn ($r) => $r->whereIn('name', [Role::Admin->value, Role::Mentor->value])));
    }

    /**
     * @param  array<string, mixed>  $input
     */
    public function handle(User $organizer, ?Meeting $meeting, array $input): Meeting
    {
        if ($meeting && ! $meeting->status->isUpcoming()) {
            throw ValidationException::withMessages(['title' => __('Only upcoming meetings can be changed.')]);
        }

        $data = Validator::make($input, [
            'type' => ['required', Rule::enum(MeetingType::class)],
            'title' => ['required', 'string', 'max:160'],
            'description' => ['nullable', 'string', 'max:5000'],
            'agenda' => ['nullable', 'string', 'max:5000'],
            'starts_at' => ['required', 'string'],
            'ends_at' => ['required', 'string'],
            'location' => ['nullable', 'string', 'max:255'],
            'meeting_url' => ['nullable', 'url:https,http', 'max:2048'],
            'participant_ids' => ['required', 'array', 'min:1', 'max:50'],
            'participant_ids.*' => ['integer', 'distinct'],
            'reason' => ['nullable', 'string', 'max:500'],
        ], attributes: ['participant_ids' => __('participants'), 'meeting_url' => __('meeting link')])->validate();

        $type = MeetingType::from($data['type']);
        $start = UserTime::parse($data['starts_at'], $organizer, 'starts_at');
        $end = UserTime::parse($data['ends_at'], $organizer, 'ends_at');
        $this->validateTimes($start, $end, $meeting);

        $ids = collect($data['participant_ids'])->map(fn ($id) => (int) $id)->unique()->values();
        $participants = self::invitable($organizer)->whereIn('id', $ids)->get();
        if ($participants->count() !== $ids->count()) {
            throw ValidationException::withMessages(['participant_ids' => __('You can only invite active members you work with.')]);
        }
        if ($type === MeetingType::OneOnOne && $participants->count() !== 1) {
            throw ValidationException::withMessages(['participant_ids' => __('A one-on-one meeting has exactly one participant.')]);
        }

        $timeChanged = $meeting && (! $meeting->starts_at->equalTo($start) || ! $meeting->ends_at->equalTo($end));

        [$meeting, $added] = DB::transaction(function () use ($organizer, $meeting, $data, $type, $start, $end, $participants, $timeChanged) {
            // Serializes scheduling for the people involved, so two requests cannot book the same slot.
            User::whereIn('id', $participants->pluck('id')->push($organizer->id))->orderBy('id')->lockForUpdate()->get(['id']);
            $this->guardConflicts($organizer, $participants, $start, $end, $meeting);

            $values = [
                'type' => $type, 'title' => $data['title'], 'description' => ($data['description'] ?? null) ?: null,
                'agenda' => ($data['agenda'] ?? null) ?: null, 'starts_at' => $start, 'ends_at' => $end,
                'location' => ($data['location'] ?? null) ?: null, 'meeting_url' => ($data['meeting_url'] ?? null) ?: null,
            ];

            if ($meeting === null) {
                $meeting = Meeting::create($values + [
                    'organizer_id' => $organizer->id, 'timezone' => $organizer->timezoneName(), 'status' => MeetingStatus::Scheduled,
                ]);
                $meeting->participants()->attach($participants->pluck('id'));
                $meeting->changes()->create(['user_id' => $organizer->id, 'kind' => 'created', 'created_at' => now()]);
                app(AuditLogger::class)->record('meeting.created', $meeting, ['participants' => $participants->count()], $organizer);

                return [$meeting, $participants];
            }

            $previous = [$meeting->starts_at, $meeting->ends_at];
            $meeting->fill($values);
            if ($timeChanged) {
                $meeting->status = MeetingStatus::Rescheduled;
                $meeting->reschedule_count++;
            }
            $meeting->save();

            $before = $meeting->participants()->pluck('users.id');
            $meeting->participants()->sync($participants->pluck('id'));
            $added = $participants->whereNotIn('id', $before);

            $meeting->changes()->create([
                'user_id' => $organizer->id, 'kind' => $timeChanged ? 'rescheduled' : 'updated', 'created_at' => now(),
                'previous_starts_at' => $timeChanged ? $previous[0] : null, 'previous_ends_at' => $timeChanged ? $previous[1] : null,
                'reason' => ($data['reason'] ?? null) ?: null,
            ]);

            return [$meeting, $added];
        });

        $meeting->unsetRelation('participants');
        $notify = app(MentorshipNotifications::class);
        if ($timeChanged) {
            $notify->meetingChanged($meeting, 'rescheduled', $organizer);
        }
        if ($added->isNotEmpty()) {
            $notify->meetingChanged($meeting, 'created', $organizer, $added->values());
        }

        return $meeting;
    }

    protected function validateTimes(Carbon $start, Carbon $end, ?Meeting $meeting): void
    {
        $minutes = $start->diffInMinutes($end, false);
        $timeChanged = ! $meeting || ! $meeting->starts_at->equalTo($start) || ! $meeting->ends_at->equalTo($end);

        if ($timeChanged && $start->isPast()) {
            throw ValidationException::withMessages(['starts_at' => __('The meeting must start in the future.')]);
        }
        if ($minutes < (int) config('mentorship.meetings.min_duration_minutes')) {
            throw ValidationException::withMessages(['ends_at' => __('The meeting must last at least :minutes minutes.', ['minutes' => config('mentorship.meetings.min_duration_minutes')])]);
        }
        if ($minutes > (int) config('mentorship.meetings.max_duration_minutes')) {
            throw ValidationException::withMessages(['ends_at' => __('The meeting cannot last more than :hours hours.', ['hours' => round(config('mentorship.meetings.max_duration_minutes') / 60, 1)])]);
        }
    }

    /**
     * @param  Collection<int, User>  $participants
     */
    protected function guardConflicts(User $organizer, Collection $participants, Carbon $start, Carbon $end, ?Meeting $meeting): void
    {
        $people = $participants->keyBy('id')->put($organizer->id, $organizer);
        $ids = $people->keys();

        $overlapping = Meeting::whereIn('status', MeetingStatus::upcoming())
            ->where('starts_at', '<', $end)->where('ends_at', '>', $start)
            ->when($meeting, fn ($q) => $q->whereKeyNot($meeting->id))
            ->where(fn ($q) => $q->whereIn('organizer_id', $ids)->orWhereHas('participants', fn ($p) => $p->whereIn('users.id', $ids)))
            ->with('participants:id')
            ->get();

        $busy = $overlapping->flatMap(fn (Meeting $m) => $m->participants->pluck('id')->push($m->organizer_id))
            ->intersect($ids)->unique();

        if ($busy->isNotEmpty()) {
            throw ValidationException::withMessages(['starts_at' => __('Scheduling conflict: :names already have a meeting at this time.', [
                'names' => $busy->map(fn ($id) => $id === $organizer->id ? __('you') : $people[$id]->name)->implode(', '),
            ])]);
        }
    }
}
