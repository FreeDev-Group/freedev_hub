<div>
    <x-ui.page-header :heading="$project->name" :description="$project->description" :breadcrumbs="[__('Projects') => route('projects.index'), $project->name => null]">
        <x-slot:actions>
            <x-ui.badge :value="$project->status" />
            @if ($project->isClosed())
                <flux:badge size="sm" color="green" icon="lock-closed">{{ __('Closed') }}</flux:badge>
            @endif
            @if ($canDiscuss)
                <flux:button icon="chat-bubble-left-right" :href="route('messages.index', ['project' => $project->id])" wire:navigate>{{ __('Discussion') }}</flux:button>
            @endif
            @if ($canManage)
                <flux:button variant="primary" icon="plus" wire:click="$dispatch('create-task')">{{ __('New task') }}</flux:button>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-6 flex flex-wrap items-center gap-x-6 gap-y-2 text-sm text-zinc-500 dark:text-zinc-400">
        <span class="flex items-center gap-1.5"><flux:icon.user-circle variant="micro" />{{ $leads->pluck('name')->join(', ') }}</span>
        <span class="flex items-center gap-1.5"><flux:icon.user-group variant="micro" />{{ trans_choice(':count mentee|:count mentees', $mentees->count()) }}</span>
        @if ($project->starts_on || $project->due_on)
            <span class="flex items-center gap-1.5"><flux:icon.calendar variant="micro" />{{ $project->starts_on?->isoFormat('ll') ?? '…' }} – {{ $project->due_on?->isoFormat('ll') ?? '…' }}</span>
        @endif
        @foreach ($project->repositories as $repository)
            <a href="{{ $repository->url() }}" target="_blank" rel="noopener noreferrer" class="flex items-center gap-1.5 hover:text-zinc-800 dark:hover:text-white"><flux:icon.code-bracket variant="micro" />{{ $repository->full_name }}</a>
        @endforeach
    </div>

    <div class="mb-4 flex flex-col gap-3">
        <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" class="w-fit" :aria-label="__('Sections')">
            <flux:radio value="board" icon="view-columns" :label="__('Board')" />
            <flux:radio value="list" icon="list-bullet" :label="__('List')" />
            <flux:radio value="milestones" icon="flag" :label="__('Milestones')" />
            <flux:radio value="evaluations" icon="clipboard-document-check" :label="__('Evaluations')" />
            @if ($project->repositories->isNotEmpty())
                <flux:radio value="activity" icon="code-bracket" :label="__('GitHub')" />
            @endif
            @if ($canManage)
                <flux:radio value="settings" icon="cog-6-tooth" :label="__('Settings')" />
            @endif
        </flux:radio.group>

        @if (in_array($tab, ['board', 'list'], true))
            <div class="flex flex-col gap-2 sm:flex-row sm:flex-wrap sm:items-center">
                <flux:input wire:model.live.debounce.300ms="search" size="sm" icon="magnifying-glass" :placeholder="__('Search tasks')" class="sm:max-w-52" :aria-label="__('Search')" clearable />
                <flux:select wire:model.live="assignee" size="sm" class="sm:max-w-44" :aria-label="__('Assignee')">
                    <flux:select.option value="">{{ __('Anyone') }}</flux:select.option>
                    @foreach ($mentees as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="milestone" size="sm" class="sm:max-w-44" :aria-label="__('Milestone')">
                    <flux:select.option value="">{{ __('All milestones') }}</flux:select.option>
                    @foreach ($milestones as $option)
                        <flux:select.option :value="$option->id">{{ $option->title }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model.live="priority" size="sm" class="sm:max-w-36" :aria-label="__('Priority')">
                    <flux:select.option value="">{{ __('Any priority') }}</flux:select.option>
                    @foreach ($priorities as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                @if ($filtered)
                    <flux:button size="sm" variant="ghost" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
                @endif
            </div>
        @endif
    </div>

    @error('task')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :heading="$message" />
    @enderror

    @if ($tab === 'board')
        @if ($totalTasks === 0)
            <x-ui.panel :padded="false">
                <x-ui.empty-state icon="view-columns" :heading="__('No tasks yet')" :description="$canManage ? __('Break the project into tasks and assign them to mentees.') : __('Tasks created by the lead mentor will appear here.')">
                    @if ($canManage)
                        <flux:button size="sm" icon="plus" wire:click="$dispatch('create-task')">{{ __('New task') }}</flux:button>
                    @endif
                </x-ui.empty-state>
            </x-ui.panel>
        @else
            @if ($filtered)
                <flux:text size="sm" class="mb-3">{{ __('Drag and drop is disabled while filters are active.') }}</flux:text>
            @endif
            <div class="-mx-4 overflow-x-auto px-4 pb-2 sm:mx-0 sm:px-0">
                <div class="grid min-w-[64rem] grid-cols-5 gap-4">
                    @foreach ($columns as $status => $tasks)
                        @php($statusEnum = \App\Enums\WorkStatus::from($status))
                        @php($sortable = ! $filtered && in_array($status, $movable, true))
                        <section class="flex min-h-48 flex-col rounded-xl bg-zinc-100/70 p-2 dark:bg-zinc-900/60" aria-label="{{ $statusEnum->label() }}">
                            <header class="flex items-center gap-2 px-1.5 pb-2 pt-1">
                                <x-ui.badge :value="$statusEnum" />
                                <span class="text-xs text-zinc-500 tabular-nums">{{ $tasks->count() }}</span>
                                @unless (in_array($status, $movable, true))
                                    <flux:tooltip :content="__('Reached through submissions and mentor reviews.')">
                                        <flux:icon.lock-closed variant="micro" class="ms-auto text-zinc-400" />
                                    </flux:tooltip>
                                @endunless
                            </header>
                            <div class="flex flex-1 flex-col gap-2"
                                @if ($sortable) wire:sort="moveTask" wire:sort:group="board" wire:sort:group-id="{{ $status }}" @endif>
                                @foreach ($tasks as $task)
                                    <div wire:key="card-{{ $task->id }}" @if ($sortable) wire:sort:item="{{ $task->id }}" @endif>
                                        <x-task-card :task="$task" />
                                    </div>
                                @endforeach
                            </div>
                        </section>
                    @endforeach
                </div>
            </div>
        @endif
    @elseif ($tab === 'list')
        <x-ui.panel :padded="false">
            @if ($listTasks->isEmpty())
                <x-ui.empty-state icon="list-bullet" :heading="$filtered ? __('No matching tasks') : __('No tasks yet')" :description="$filtered ? __('Try a different search or clear the filters.') : __('Tasks will be listed here.')" />
            @else
                <x-ui.table :caption="__('Tasks')">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Task') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Priority') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Assignees') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Milestone') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Due') }}</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($listTasks as $task)
                        <tr wire:key="row-{{ $task->id }}" class="cursor-pointer hover:bg-zinc-50 dark:hover:bg-zinc-800/40" wire:click="$dispatch('open-task', { id: {{ $task->id }} })">
                            <x-ui.table.td class="whitespace-normal">
                                <button type="button" class="flex items-center gap-2 text-start font-medium text-zinc-900 hover:underline dark:text-white">
                                    {{ $task->title }}
                                    @if ($task->isBlocked())
                                        <flux:icon.exclamation-triangle variant="micro" class="text-red-500" />
                                    @endif
                                </button>
                            </x-ui.table.td>
                            <x-ui.table.td><x-ui.badge :value="$task->status" /></x-ui.table.td>
                            <x-ui.table.td><x-ui.badge :value="$task->priority" /></x-ui.table.td>
                            <x-ui.table.td>{{ $task->assignees->pluck('name')->join(', ') ?: '—' }}</x-ui.table.td>
                            <x-ui.table.td>{{ $task->milestone?->title ?? '—' }}</x-ui.table.td>
                            <x-ui.table.td>
                                @if ($task->due_on)
                                    <span @class(['font-medium text-red-600 dark:text-red-400' => $task->isOverdue(), 'text-zinc-500' => ! $task->isOverdue()])>{{ $task->due_on->isoFormat('ll') }}</span>
                                @else
                                    <span class="text-zinc-400">—</span>
                                @endif
                            </x-ui.table.td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.panel>
    @elseif ($tab === 'milestones')
        @livewire(\App\Livewire\Projects\Milestones::class, ['project' => $project], key('milestones-'.$project->id))
    @elseif ($tab === 'evaluations')
        @livewire(\App\Livewire\Projects\Evaluations::class, ['project' => $project], key('evaluations-'.$project->id))
    @elseif ($tab === 'activity' && $project->repositories->isNotEmpty())
        @livewire(\App\Livewire\Projects\Activity::class, ['project' => $project], key('activity-'.$project->id))
    @elseif ($tab === 'settings')
        @livewire(\App\Livewire\Projects\Settings::class, ['project' => $project], key('settings-'.$project->id))
    @endif

    @if ($initialTask)
        <div wire:init="openInitialTask"></div>
    @endif

    @livewire(\App\Livewire\Projects\TaskPanel::class, ['project' => $project], key('task-panel-'.$project->id))
    @livewire(\App\Livewire\Reviews\SubmitWorkModal::class, key('submit-work'))
</div>
