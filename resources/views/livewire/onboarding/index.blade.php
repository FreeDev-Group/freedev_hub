<div>
    <x-ui.page-header :heading="__('Onboarding')" :description="$monitors ? __('Onboarding of every mentee, across cohorts.') : __('Onboarding of the mentees you currently mentor.')" />

    <div class="mb-6 grid gap-4 sm:grid-cols-3">
        <x-ui.stat :label="__('In progress')" :value="$stats['in_progress']" icon="list-bullet" />
        <x-ui.stat :label="__('Delayed')" :value="$stats['delayed']" icon="clock" :hint="__('Past the expected date (:days days)', ['days' => config('mentorship.onboarding.expected_days')])" />
        <x-ui.stat :label="__('Completed')" :value="$stats['completed']" icon="check-circle" :hint="__('Approved by the mentor since tracking started')" />
    </div>

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search mentees')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="status" class="sm:max-w-44" :aria-label="__('Status')">
                <flux:select.option value="in_progress">{{ __('In progress') }}</flux:select.option>
                <flux:select.option value="delayed">{{ __('Delayed') }}</flux:select.option>
                <flux:select.option value="completed">{{ __('Completed') }}</flux:select.option>
                <flux:select.option value="all">{{ __('All') }}</flux:select.option>
            </flux:select>
            @if ($cohorts->count() > 1)
                <flux:select wire:model.live="cohort" class="sm:max-w-44" :aria-label="__('Cohort')">
                    <flux:select.option value="">{{ __('All cohorts') }}</flux:select.option>
                    @foreach ($cohorts as $option)<flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>@endforeach
                </flux:select>
            @endif
            @if ($filtered)<flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>@endif
        </x-ui.toolbar>

        <div wire:loading.delay.class="opacity-60">
        @if ($mentees->isEmpty())
            <x-ui.empty-state icon="list-bullet" :heading="$filtered ? __('No matching mentees') : __('No onboarding in progress')" :description="$filtered ? __('Try a different search or clear the filters.') : __('New mentees appear here until their mentor approves their onboarding.')" />
        @else
            <x-ui.table :caption="__('Onboarding')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Mentee') }}</x-ui.table.th>
                    <x-ui.table.th class="hidden md:table-cell">{{ __('Cohort') }}</x-ui.table.th>
                    @if ($monitors)<x-ui.table.th class="hidden lg:table-cell">{{ __('Mentor') }}</x-ui.table.th>@endif
                    <x-ui.table.th>{{ __('Progress') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($mentees as $mentee)
                    @php($s = $summaries[$mentee->id])
                    <tr wire:key="onboarding-{{ $mentee->id }}">
                        <x-ui.table.td><a href="{{ route('mentees.show', ['mentee' => $mentee, 'tab' => 'onboarding']) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $mentee->name }}</a></x-ui.table.td>
                        <x-ui.table.td class="hidden md:table-cell">{{ $mentee->cohort?->name ?? '—' }}</x-ui.table.td>
                        @if ($monitors)<x-ui.table.td class="hidden lg:table-cell">{{ $mentee->activeMentorship?->mentor?->name ?? __('Not assigned') }}</x-ui.table.td>@endif
                        <x-ui.table.td class="w-56"><x-ui.progress :value="$s['percent']" :label="__('Onboarding progress')" /></x-ui.table.td>
                        <x-ui.table.td>
                            @if ($s['completed'])
                                <flux:badge size="sm" color="green">{{ $s['onboarding']->backfilled ? __('Before onboarding') : __('Completed') }}</flux:badge>
                            @elseif ($s['ready'])
                                <flux:badge size="sm" color="amber">{{ __('Ready for approval') }}</flux:badge>
                            @elseif ($s['onboarding']->isDelayed())
                                <flux:badge size="sm" color="red">{{ __('Delayed') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="blue">{{ __('In progress') }}</flux:badge>
                            @endif
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pagination :paginator="$mentees" />
        @endif
        </div>
    </x-ui.panel>
</div>
