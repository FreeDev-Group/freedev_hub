<?php

namespace App\Livewire\Meetings\Concerns;

use App\Actions\Meetings\ScheduleMeeting;
use App\Enums\MeetingType;
use App\Models\Meeting;
use App\Support\UserTime;
use Illuminate\Support\Facades\Auth;

/** Meeting form shared by the creation (index) and edition (meeting page) modals. */
trait EditsMeeting
{
    public string $type = 'one_on_one';

    public string $title = '';

    public string $description = '';

    public string $agenda = '';

    public string $starts_at = '';

    public string $ends_at = '';

    public string $location = '';

    public string $meeting_url = '';

    public string $reason = '';

    /** @var list<string> */
    public array $participant_ids = [];

    protected function fillMeetingForm(?Meeting $meeting): void
    {
        $user = Auth::user();
        $this->resetValidation();

        if ($meeting === null) {
            $this->reset('title', 'description', 'agenda', 'location', 'meeting_url', 'reason', 'participant_ids');
            $this->type = MeetingType::OneOnOne->value;
            $start = now($user->timezoneName())->addDay()->setTime(10, 0);
            $this->starts_at = $start->format(UserTime::INPUT_FORMAT);
            $this->ends_at = $start->copy()->addHour()->format(UserTime::INPUT_FORMAT);

            return;
        }

        $this->type = $meeting->type->value;
        $this->title = $meeting->title;
        $this->description = (string) $meeting->description;
        $this->agenda = (string) $meeting->agenda;
        $this->starts_at = UserTime::input($meeting->starts_at, $user);
        $this->ends_at = UserTime::input($meeting->ends_at, $user);
        $this->location = (string) $meeting->location;
        $this->meeting_url = (string) $meeting->meeting_url;
        $this->reason = '';
        $this->participant_ids = $meeting->participants()->pluck('users.id')->map(fn ($id) => (string) $id)->all();
    }

    protected function meetingInput(): array
    {
        return [
            'type' => $this->type, 'title' => $this->title, 'description' => $this->description, 'agenda' => $this->agenda,
            'starts_at' => $this->starts_at, 'ends_at' => $this->ends_at, 'location' => $this->location,
            'meeting_url' => $this->meeting_url, 'reason' => $this->reason,
            'participant_ids' => array_map('intval', $this->participant_ids),
        ];
    }

    protected function invitableOptions()
    {
        return ScheduleMeeting::invitable(Auth::user())->with('roles:id,name')->orderBy('name')->get(['id', 'name']);
    }
}
