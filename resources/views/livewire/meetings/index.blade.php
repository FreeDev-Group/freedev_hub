<div>
    @if ($openOnLoad)<div wire:init="openCreate"></div>@endif

    <x-ui.page-header :heading="__('Meetings')" :description="__('Mentorship meetings you organize or take part in. Times are shown in :zone.', ['zone' => auth()->user()->timezoneName()])">
        @if ($canCreate)
            <x-slot:actions><flux:button variant="primary" icon="plus" wire:click="openCreate">{{ __('Schedule meeting') }}</flux:button></x-slot:actions>
        @endif
    </x-ui.page-header>

    <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" class="mb-6 w-fit" :aria-label="__('Sections')">
        <flux:radio value="upcoming" :label="__('Upcoming')" />
        <flux:radio value="past" :label="__('History')" />
        <flux:radio value="actions" :label="__('My follow-up actions')" />
    </flux:radio.group>

    <x-ui.panel :padded="false">
        @if ($tab !== 'actions')
            <x-ui.toolbar>
                <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search meetings')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
                <flux:select wire:model.live="filterType" class="sm:max-w-52" :aria-label="__('Type')">
                    <flux:select.option value="">{{ __('All types') }}</flux:select.option>
                    @foreach ($types as $option)<flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>@endforeach
                </flux:select>
                @if ($monitors)
                    <flux:select wire:model.live="scope" class="sm:max-w-52" :aria-label="__('Scope')">
                        <flux:select.option value="">{{ __('My meetings') }}</flux:select.option>
                        <flux:select.option value="all">{{ __('All organization meetings') }}</flux:select.option>
                    </flux:select>
                @endif
                @if ($filtered)<flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>@endif
            </x-ui.toolbar>
        @endif

        <div wire:loading.delay.class="opacity-60">
        @if ($tab === 'actions')
            @if ($actions->isEmpty())
                <x-ui.empty-state icon="clipboard-document-check" :heading="__('No follow-up action')" :description="__('Actions assigned to you in published meeting reports appear here.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($actions as $item)
                        <li class="flex flex-col gap-2 px-5 py-3.5 sm:flex-row sm:items-center sm:gap-4" wire:key="action-{{ $item->id }}">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $item->title }}</span>
                                    @if ($item->isOverdue())<flux:badge size="sm" color="red" icon="clock">{{ __('Overdue') }}</flux:badge>@endif
                                </div>
                                <flux:text size="sm" class="mt-0.5">
                                    <a href="{{ route('meetings.show', $item->meeting_id) }}" wire:navigate class="hover:underline">{{ $item->meeting->title }}</a>
                                    @if ($item->due_on) · {{ __('Due :date', ['date' => $item->due_on->isoFormat('ll')]) }} @endif
                                    @if ($item->task) · {{ __('Task: :title', ['title' => $item->task->title]) }} @endif
                                    @if ($item->goal) · {{ __('Goal: :title', ['title' => $item->goal->title]) }} @endif
                                </flux:text>
                            </div>
                            @if ($item->status->isOpen())
                                <flux:select size="sm" class="sm:max-w-40" wire:change="setActionStatus({{ $item->id }}, $event.target.value)" :aria-label="__('Status')">
                                    @foreach ([\App\Enums\ActionItemStatus::Pending, \App\Enums\ActionItemStatus::InProgress, \App\Enums\ActionItemStatus::Completed] as $option)
                                        <flux:select.option :value="$option->value" :selected="$item->status === $option">{{ $option->label() }}</flux:select.option>
                                    @endforeach
                                </flux:select>
                            @else
                                <x-ui.badge :value="$item->status" />
                            @endif
                        </li>
                    @endforeach
                </ul>
                <x-ui.pagination :paginator="$actions" />
            @endif
        @elseif ($meetings->isEmpty())
            <x-ui.empty-state icon="calendar-days" :heading="$filtered ? __('No matching meetings') : ($tab === 'past' ? __('No past meeting') : __('No upcoming meeting'))"
                :description="$canCreate ? __('Schedule one-on-one or group meetings with your mentees.') : __('Meetings your mentor schedules with you appear here.')" />
        @else
            <x-ui.table :caption="__('Meetings')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Meeting') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('When') }}</x-ui.table.th>
                    <x-ui.table.th class="hidden md:table-cell">{{ __('Participants') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($meetings as $meeting)
                    <tr wire:key="meeting-{{ $meeting->id }}">
                        <x-ui.table.td>
                            <a href="{{ route('meetings.show', $meeting) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $meeting->title }}</a>
                            <span class="block text-xs text-zinc-500">{{ $meeting->type->label() }} · {{ $meeting->organizer->name }}</span>
                        </x-ui.table.td>
                        <x-ui.table.td>{{ \App\Support\UserTime::range($meeting->starts_at, $meeting->ends_at, auth()->user()) }}</x-ui.table.td>
                        <x-ui.table.td class="hidden md:table-cell">{{ $meeting->participants->pluck('name')->take(3)->implode(', ') }}@if ($meeting->participants->count() > 3) {{ __('+:count more', ['count' => $meeting->participants->count() - 3]) }}@endif</x-ui.table.td>
                        <x-ui.table.td>
                            <x-ui.badge :value="$meeting->status" />
                            @if ($meeting->report?->isPublished())<flux:badge size="sm" color="zinc" icon="document-check" class="ms-1">{{ __('Report') }}</flux:badge>@endif
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pagination :paginator="$meetings" />
        @endif
        </div>
    </x-ui.panel>

    @if ($canCreate)
        <flux:modal name="meeting-form" class="w-full max-w-2xl">
            <form wire:submit="create" class="space-y-5">
                <flux:heading size="lg">{{ __('Schedule a meeting') }}</flux:heading>
                @include('livewire.meetings.form')
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Schedule') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
