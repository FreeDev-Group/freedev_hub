@php($user = auth()->user())
@php($r = $meeting->report)
<div>
    <x-ui.page-header :heading="$meeting->title" :description="$meeting->type->label().' · '.__('Organized by :name', ['name' => $meeting->organizer->name])"
        :breadcrumbs="[__('Meetings') => route('meetings.index'), $meeting->title => null]">
        <x-slot:actions>
            <x-ui.badge :value="$meeting->status" />
            @if ($canShare)
                <flux:button size="sm" icon="share" :href="route('messages.index', ['share' => 'meeting:'.$meeting->id])" wire:navigate>{{ __('Share in a conversation') }}</flux:button>
            @endif
            @if ($canUpdate)
                <flux:button size="sm" icon="pencil-square" wire:click="edit">{{ __('Edit or reschedule') }}</flux:button>
                <flux:modal.trigger name="cancel-meeting"><flux:button size="sm" variant="danger">{{ __('Cancel meeting') }}</flux:button></flux:modal.trigger>
            @endif
            @if ($canComplete)
                <flux:button size="sm" variant="primary" icon="check" wire:click="openComplete">{{ __('Mark as held') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Details')">
                <dl class="grid gap-4 text-sm sm:grid-cols-2">
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('When') }}</dt>
                        <dd class="mt-1 font-medium text-zinc-900 dark:text-white">{{ \App\Support\UserTime::range($meeting->starts_at, $meeting->ends_at, $user) }}</dd>
                        <dd class="text-xs text-zinc-500">{{ $user->timezoneName() }} @if ($meeting->timezone !== $user->timezoneName()) · {{ __('scheduled in :zone', ['zone' => $meeting->timezone]) }} @endif</dd></div>
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Where') }}</dt>
                        <dd class="mt-1 text-zinc-900 dark:text-white">
                            {{ $meeting->location ?: ($meeting->meeting_url ? '' : '—') }}
                            @if ($meeting->meeting_url)<flux:link :href="$meeting->meeting_url" external>{{ __('Join the meeting') }}</flux:link>@endif
                        </dd></div>
                    @if ($meeting->agenda)
                        <div class="sm:col-span-2"><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Agenda') }}</dt><dd class="mt-1 whitespace-pre-line text-zinc-900 dark:text-white">{{ $meeting->agenda }}</dd></div>
                    @endif
                    @if ($meeting->description)
                        <div class="sm:col-span-2"><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Description') }}</dt><dd class="mt-1 whitespace-pre-line text-zinc-900 dark:text-white">{{ $meeting->description }}</dd></div>
                    @endif
                    @if ($meeting->cancel_reason)
                        <div class="sm:col-span-2"><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Cancellation reason') }}</dt><dd class="mt-1 text-zinc-900 dark:text-white">{{ $meeting->cancel_reason }}</dd></div>
                    @endif
                </dl>
            </x-ui.panel>

            @if ($canWriteReport && ! $r?->isPublished())
                <x-ui.panel :heading="__('Meeting report')" :description="__('Draft — visible to you only until you publish it. Private notes are never part of the report.')">
                    <form wire:submit="saveReport" class="space-y-4">
                        <flux:textarea wire:model="report.summary" :label="__('Discussion summary')" rows="4" :description="__('Required to publish.')" />
                        <div class="grid gap-4 sm:grid-cols-2">
                            <flux:textarea wire:model="report.challenges" :label="__('Identified challenges')" rows="3" />
                            <flux:textarea wire:model="report.progress_observations" :label="__('Progress observations')" rows="3" />
                            <flux:textarea wire:model="report.mentor_feedback" :label="__('Mentor feedback')" rows="3" />
                            <flux:textarea wire:model="report.decisions" :label="__('Decisions')" rows="3" />
                        </div>
                        <flux:textarea wire:model="report.recommendations" :label="__('Recommendations')" rows="3" />
                        <flux:field>
                            <flux:label>{{ __('Supporting attachments') }}</flux:label>
                            <input type="file" wire:model="upload" class="block w-full text-sm text-zinc-600 file:me-3 file:rounded-md file:border-0 file:bg-zinc-100 file:px-3 file:py-1.5 file:text-sm dark:text-zinc-300 dark:file:bg-zinc-800" />
                            <div wire:loading wire:target="upload" class="text-xs text-zinc-500">{{ __('Uploading…') }}</div>
                            <flux:error name="upload" />
                            @if ($r?->attachments?->isNotEmpty())
                                <ul class="mt-2 space-y-1 text-sm">
                                    @foreach ($r->attachments as $file)
                                        <li class="flex items-center gap-2" wire:key="file-{{ $file->id }}">
                                            <flux:link :href="route('meeting-attachments.show', $file)">{{ $file->original_name }}</flux:link>
                                            <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeAttachment({{ $file->id }})" :aria-label="__('Remove')" />
                                        </li>
                                    @endforeach
                                </ul>
                            @endif
                        </flux:field>
                        <flux:error name="summary" />
                        <div class="flex justify-end gap-2">
                            <flux:button type="submit">{{ __('Save draft') }}</flux:button>
                            <flux:modal.trigger name="publish-report"><flux:button variant="primary">{{ __('Publish report') }}</flux:button></flux:modal.trigger>
                        </div>
                    </form>
                </x-ui.panel>
            @elseif ($canViewReport && $r)
                <x-ui.panel :heading="__('Meeting report')" :description="__('Published :date by :name', ['date' => $r->published_at?->isoFormat('ll'), 'name' => $r->author->name])">
                    <dl class="space-y-4 text-sm">
                        @foreach (['summary' => __('Discussion summary'), 'challenges' => __('Identified challenges'), 'progress_observations' => __('Progress observations'), 'mentor_feedback' => __('Mentor feedback'), 'decisions' => __('Decisions'), 'recommendations' => __('Recommendations')] as $field => $label)
                            @if ($r->{$field})
                                <div><dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line text-zinc-900 dark:text-white">{{ $r->{$field} }}</dd></div>
                            @endif
                        @endforeach
                        @if ($r->attachments->isNotEmpty())
                            <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Supporting attachments') }}</dt>
                                <dd class="mt-1 space-y-1">@foreach ($r->attachments as $file)<div><flux:link :href="route('meeting-attachments.show', $file)">{{ $file->original_name }}</flux:link></div>@endforeach</dd></div>
                        @endif
                    </dl>
                </x-ui.panel>
            @elseif ($meeting->status === \App\Enums\MeetingStatus::Completed)
                <x-ui.panel :heading="__('Meeting report')"><flux:text size="sm">{{ __('The report has not been published yet.') }}</flux:text></x-ui.panel>
            @endif

            @if ($canViewReport && ($actionItems->isNotEmpty() || $canWriteReport))
                <x-ui.panel :heading="__('Follow-up actions')" :padded="false">
                    @if ($canWriteReport)
                        <x-slot:actions><flux:button size="sm" icon="plus" wire:click="openAction">{{ __('Add action') }}</flux:button></x-slot:actions>
                    @endif
                    @if ($actionItems->isEmpty())
                        <x-ui.empty-state icon="clipboard-document-check" :heading="__('No follow-up action')" :description="__('Assign actions to attendees, with deadlines; they are notified when the report is published.')" />
                    @else
                        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($actionItems as $item)
                                <li class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:gap-4" wire:key="item-{{ $item->id }}">
                                    <div class="min-w-0 flex-1">
                                        <div class="flex flex-wrap items-center gap-2">
                                            <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $item->title }}</span>
                                            @if ($item->isOverdue())<flux:badge size="sm" color="red" icon="clock">{{ __('Overdue') }}</flux:badge>@endif
                                        </div>
                                        <flux:text size="sm" class="mt-0.5">
                                            {{ $item->assignee->name }}
                                            @if ($item->due_on) · {{ __('Due :date', ['date' => $item->due_on->isoFormat('ll')]) }} @endif
                                            @if ($item->task) · <a class="hover:underline" href="{{ route('projects.show', ['project' => $item->task->project_id, 'task' => $item->task_id]) }}" wire:navigate>{{ __('Task: :title', ['title' => $item->task->title]) }}</a> @endif
                                            @if ($item->goal) · {{ __('Goal: :title', ['title' => $item->goal->title]) }} @endif
                                        </flux:text>
                                        @if ($item->description)<flux:text size="sm" class="mt-1">{{ $item->description }}</flux:text>@endif
                                    </div>
                                    @if ($item->status->isOpen() && ($user->id === $item->assignee_id || $canWriteReport))
                                        <flux:select size="sm" class="sm:max-w-40" wire:change="setActionStatus({{ $item->id }}, $event.target.value)" :aria-label="__('Status')">
                                            @foreach ($statuses as $option)
                                                @continue($option === \App\Enums\ActionItemStatus::Cancelled && ! $canWriteReport)
                                                <flux:select.option :value="$option->value" :selected="$item->status === $option">{{ $option->label() }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                    @else
                                        <x-ui.badge :value="$item->status" />
                                    @endif
                                    @if ($canWriteReport)
                                        <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="openAction({{ $item->id }})" :aria-label="__('Edit')" />
                                    @endif
                                </li>
                            @endforeach
                        </ul>
                    @endif
                </x-ui.panel>
            @endif
        </div>

        <div class="space-y-6">
            <x-ui.panel :heading="__('Participants')" :padded="false">
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    <li class="flex items-center justify-between gap-2 px-5 py-2.5 text-sm"><span class="font-medium text-zinc-900 dark:text-white">{{ $meeting->organizer->name }}</span><flux:badge size="sm" color="violet">{{ __('Organizer') }}</flux:badge></li>
                    @foreach ($meeting->participants as $person)
                        <li class="flex items-center justify-between gap-2 px-5 py-2.5 text-sm" wire:key="p-{{ $person->id }}">
                            <span class="text-zinc-900 dark:text-white">{{ $person->name }}</span>
                            @if ($person->pivot->attendance)
                                <x-ui.badge :value="\App\Enums\Attendance::from($person->pivot->attendance)" />
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.panel>

            @if ($canPrivateNote)
                <x-ui.panel :heading="__('My private notes')" :description="__('Encrypted and visible to you only — never shared in the report.')">
                    <form wire:submit="savePrivateNote" class="space-y-3">
                        <flux:textarea wire:model="privateNote" rows="4" :aria-label="__('Private notes')" />
                        <div class="flex justify-end"><flux:button size="sm" type="submit">{{ __('Save') }}</flux:button></div>
                    </form>
                </x-ui.panel>
            @endif

            <x-ui.panel :heading="__('History')">
                <ol class="space-y-3 text-sm">
                    @foreach ($meeting->changes as $change)
                        <li wire:key="change-{{ $change->id }}">
                            <span class="font-medium text-zinc-900 dark:text-white">{{ match ($change->kind) {
                                'created' => __('Scheduled'), 'rescheduled' => __('Rescheduled'), 'cancelled' => __('Cancelled'), 'completed' => __('Marked as held'), default => __('Updated'),
                            } }}</span>
                            <span class="text-zinc-500"> · {{ $change->created_at->isoFormat('lll') }} @if ($change->user) · {{ $change->user->name }} @endif</span>
                            @if ($change->previous_starts_at)
                                <div class="text-xs text-zinc-500">{{ __('Previously: :when', ['when' => \App\Support\UserTime::range($change->previous_starts_at, $change->previous_ends_at, $user)]) }}</div>
                            @endif
                            @if ($change->reason)<div class="text-xs text-zinc-500">{{ $change->reason }}</div>@endif
                        </li>
                    @endforeach
                </ol>
            </x-ui.panel>
        </div>
    </div>

    @if ($canUpdate)
        <flux:modal name="meeting-form" class="w-full max-w-2xl">
            <form wire:submit="update" class="space-y-5">
                <flux:heading size="lg">{{ __('Edit or reschedule the meeting') }}</flux:heading>
                <flux:text size="sm">{{ __('Changing the time reschedules the meeting and notifies every participant.') }}</flux:text>
                @include('livewire.meetings.form')
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="cancel-meeting" class="w-full max-w-md">
            <form wire:submit="cancel" class="space-y-5">
                <flux:heading size="lg">{{ __('Cancel this meeting?') }}</flux:heading>
                <flux:text>{{ __('Participants are notified. The meeting stays in the history.') }}</flux:text>
                <flux:input wire:model="cancelReason" :label="__('Reason')" required />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Keep the meeting') }}</flux:button></flux:modal.close>
                    <flux:button variant="danger" type="submit">{{ __('Cancel meeting') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($canComplete)
        <flux:modal name="complete-meeting" class="w-full max-w-md">
            <form wire:submit="complete" class="space-y-5">
                <flux:heading size="lg">{{ __('Mark the meeting as held') }}</flux:heading>
                <flux:text size="sm">{{ __('Record attendance. Missed meetings appear in engagement indicators.') }}</flux:text>
                @foreach ($meeting->participants as $person)
                    <flux:select wire:model="attendance.{{ $person->id }}" :label="$person->name" wire:key="att-{{ $person->id }}">
                        @foreach ($attendances as $option)<flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>@endforeach
                    </flux:select>
                @endforeach
                <flux:error name="attendance" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Confirm') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($canWriteReport)
        <x-ui.confirm-dialog name="publish-report" :heading="__('Publish the report?')" :description="__('Participants and assignees of follow-up actions are notified. Published reports cannot be changed; private notes stay private.')">
            <flux:button variant="primary" wire:click="publishReport">{{ __('Publish') }}</flux:button>
        </x-ui.confirm-dialog>

        <flux:modal name="action-item" class="w-full max-w-lg">
            <form wire:submit="saveAction" class="space-y-5">
                <flux:heading size="lg">{{ $editingActionId ? __('Edit follow-up action') : __('New follow-up action') }}</flux:heading>
                <flux:input wire:model="actionTitle" :label="__('Action')" required />
                <flux:textarea wire:model="actionDescription" :label="__('Details')" rows="2" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:select wire:model="actionAssignee" :label="__('Responsible')" required>
                        <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                        @foreach ($attendees as $person)<flux:select.option :value="$person->id">{{ $person->name }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:input type="date" wire:model="actionDue" :label="__('Follow-up deadline')" />
                </div>
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:select wire:model="actionTask" :label="__('Related task')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($tasks as $task)<flux:select.option :value="$task->id">{{ $task->project?->name }} · {{ $task->title }}</flux:select.option>@endforeach
                    </flux:select>
                    <flux:select wire:model="actionGoal" :label="__('Related development goal')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($goals as $goal)<flux:select.option :value="$goal->id">{{ $goal->mentee->name }} · {{ $goal->title }}</flux:select.option>@endforeach
                    </flux:select>
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
