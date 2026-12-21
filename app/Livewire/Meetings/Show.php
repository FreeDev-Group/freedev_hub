<?php

namespace App\Livewire\Meetings;

use App\Actions\Meetings\AddMeetingAttachment;
use App\Actions\Meetings\CancelMeeting;
use App\Actions\Meetings\CompleteMeeting;
use App\Actions\Meetings\PublishMeetingReport;
use App\Actions\Meetings\SaveActionItem;
use App\Actions\Meetings\SaveMeetingReport;
use App\Actions\Meetings\SavePrivateNote;
use App\Actions\Meetings\ScheduleMeeting;
use App\Actions\Meetings\UpdateActionItemStatus;
use App\Enums\ActionItemStatus;
use App\Enums\Attendance;
use App\Enums\MeetingType;
use App\Livewire\Meetings\Concerns\EditsMeeting;
use App\Models\DevelopmentGoal;
use App\Models\Meeting;
use App\Models\MeetingPrivateNote;
use App\Models\Task;
use App\Services\Communication\CommunicationAccess;
use Flux\Flux;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Storage;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Livewire\WithFileUploads;

class Show extends Component
{
    use EditsMeeting, WithFileUploads;

    #[Locked]
    public Meeting $meeting;

    public string $cancelReason = '';

    /** @var array<int, string> participant id => attendance */
    public array $attendance = [];

    /** @var array<string, string> report fields */
    public array $report = [];

    public $upload;

    public string $privateNote = '';

    /** Follow-up action form. */
    public ?int $editingActionId = null;

    public string $actionTitle = '';

    public string $actionDescription = '';

    public string $actionAssignee = '';

    public string $actionDue = '';

    public string $actionTask = '';

    public string $actionGoal = '';

    public function mount(Meeting $meeting): void
    {
        $this->authorize('view', $meeting);
        $this->meeting = $meeting;
        $this->loadReport();
        $this->privateNote = (string) MeetingPrivateNote::where('meeting_id', $meeting->id)->where('author_id', Auth::id())->first()?->body;
    }

    protected function loadReport(): void
    {
        $report = $this->meeting->report()->first();
        $this->report = collect(SaveMeetingReport::FIELDS)->mapWithKeys(fn ($f) => [$f => (string) $report?->{$f}])->all();
    }

    public function edit(): void
    {
        $this->authorize('update', $this->meeting);
        $this->fillMeetingForm($this->meeting);
        Flux::modal('meeting-form')->show();
    }

    public function update(ScheduleMeeting $action): void
    {
        $this->authorize('update', $this->meeting);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->meeting, $this->meetingInput());
        Flux::modal('meeting-form')->close();
        Flux::toast(__('Meeting updated.'), variant: 'success');
    }

    public function cancel(CancelMeeting $action): void
    {
        $this->authorize('cancel', $this->meeting);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->meeting, $this->cancelReason);
        Flux::modal('cancel-meeting')->close();
        Flux::toast(__('Meeting cancelled. Participants are notified.'), variant: 'success');
    }

    public function openComplete(): void
    {
        $this->authorize('complete', $this->meeting);
        $this->attendance = $this->meeting->participants()->pluck('users.id')->mapWithKeys(fn ($id) => [$id => Attendance::Attended->value])->all();
        Flux::modal('complete-meeting')->show();
    }

    public function complete(CompleteMeeting $action): void
    {
        $this->authorize('complete', $this->meeting);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->meeting, $this->attendance);
        Flux::modal('complete-meeting')->close();
        Flux::toast(__('Meeting marked as held. You can now write the report.'), variant: 'success');
    }

    public function saveReport(SaveMeetingReport $action): void
    {
        $this->authorize('writeReport', $this->meeting);
        $this->resetErrorBag();
        $action->handle(Auth::user(), $this->meeting, $this->report);
        Flux::toast(__('Report draft saved.'), variant: 'success');
    }

    public function publishReport(SaveMeetingReport $save, PublishMeetingReport $publish): void
    {
        $this->authorize('writeReport', $this->meeting);
        $this->resetErrorBag();
        Flux::modal('publish-report')->close();
        $report = $save->handle(Auth::user(), $this->meeting, $this->report);
        $publish->handle(Auth::user(), $report);
        Flux::toast(__('Report published. Participants are notified.'), variant: 'success');
    }

    public function updatedUpload(AddMeetingAttachment $action): void
    {
        $this->authorize('writeReport', $this->meeting);
        $report = (new SaveMeetingReport)->handle(Auth::user(), $this->meeting, $this->report);
        $action->handle(Auth::user(), $report, $this->upload);
        $this->reset('upload');
        Flux::toast(__('File attached.'), variant: 'success');
    }

    public function removeAttachment(int $id): void
    {
        $this->authorize('writeReport', $this->meeting);
        $report = $this->meeting->report()->firstOrFail();
        abort_if($report->isPublished(), 422);
        $attachment = $report->attachments()->findOrFail($id);
        Storage::disk($attachment->disk)->delete($attachment->path);
        $attachment->delete();
    }

    public function savePrivateNote(SavePrivateNote $action): void
    {
        $this->authorize('writePrivateNote', $this->meeting);
        $action->handle(Auth::user(), $this->meeting, $this->privateNote);
        Flux::toast(__('Private note saved.'), variant: 'success');
    }

    public function openAction(?int $id = null): void
    {
        $this->authorize('writeReport', $this->meeting);
        $this->resetValidation();
        $item = $id ? $this->meeting->actionItems()->findOrFail($id) : null;
        $this->editingActionId = $item?->id;
        $this->actionTitle = (string) $item?->title;
        $this->actionDescription = (string) $item?->description;
        $this->actionAssignee = (string) $item?->assignee_id;
        $this->actionDue = (string) $item?->due_on?->toDateString();
        $this->actionTask = (string) $item?->task_id;
        $this->actionGoal = (string) $item?->development_goal_id;
        Flux::modal('action-item')->show();
    }

    public function saveAction(SaveActionItem $action): void
    {
        $this->authorize('writeReport', $this->meeting);
        $this->resetErrorBag();
        $item = $this->editingActionId ? $this->meeting->actionItems()->findOrFail($this->editingActionId) : null;
        $action->handle(Auth::user(), $this->meeting, [
            'title' => $this->actionTitle, 'description' => $this->actionDescription,
            'assignee_id' => $this->actionAssignee === '' ? null : (int) $this->actionAssignee,
            'due_on' => $this->actionDue, 'task_id' => $this->actionTask === '' ? null : (int) $this->actionTask,
            'development_goal_id' => $this->actionGoal === '' ? null : (int) $this->actionGoal,
        ], $item);
        Flux::modal('action-item')->close();
        Flux::toast(__('Follow-up action saved.'), variant: 'success');
    }

    public function setActionStatus(int $id, string $status, UpdateActionItemStatus $action): void
    {
        $item = $this->meeting->actionItems()->with('meeting')->findOrFail($id);
        $this->authorize('updateStatus', $item);
        $action->handle(Auth::user(), $item, ActionItemStatus::from($status));
        Flux::toast(__('Follow-up action updated.'), variant: 'success');
    }

    public function render(): View
    {
        $user = Auth::user();
        $meeting = $this->meeting->load(['organizer', 'participants', 'changes.user', 'report.attachments', 'report.author']);
        $canViewReport = $user->can('viewReport', $meeting);
        $canWriteReport = $user->can('writeReport', $meeting);
        $attendeeIds = collect([$meeting->organizer_id])->concat($meeting->participants->pluck('id'));

        return view('livewire.meetings.show', [
            'canUpdate' => $user->can('update', $meeting),
            'canComplete' => $user->can('complete', $meeting),
            'canViewReport' => $canViewReport,
            'canWriteReport' => $canWriteReport,
            'canPrivateNote' => $user->can('writePrivateNote', $meeting),
            'canShare' => app(CommunicationAccess::class)->canMessage($user),
            'actionItems' => $canViewReport ? $meeting->actionItems()->with(['assignee:id,name', 'task:id,title,project_id', 'goal:id,title'])->orderBy('id')->get() : collect(),
            'types' => MeetingType::cases(),
            'invitable' => $user->can('update', $meeting) ? $this->invitableOptions() : collect(),
            'editing' => true,
            'attendances' => Attendance::cases(),
            'statuses' => ActionItemStatus::cases(),
            'attendees' => $meeting->participants->concat([$meeting->organizer])->unique('id')->sortBy('name'),
            'tasks' => $canWriteReport ? Task::whereHas('assignees', fn ($q) => $q->whereIn('users.id', $attendeeIds))->with('project:id,name')->get()->filter(fn ($t) => $user->can('view', $t)) : collect(),
            'goals' => $canWriteReport ? DevelopmentGoal::whereIn('mentee_id', $attendeeIds)->with('mentee:id,name')->orderBy('title')->get() : collect(),
        ])->title($meeting->title);
    }
}
