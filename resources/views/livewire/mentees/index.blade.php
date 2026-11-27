<div>
    <x-ui.page-header :heading="__('Mentees')" :description="__('Mentees you currently mentor.')" />

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search mentees')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            @if ($cohorts->count() > 1)
                <flux:select wire:model.live="cohort" class="sm:max-w-44" :aria-label="__('Cohort')">
                    <flux:select.option value="">{{ __('All cohorts') }}</flux:select.option>
                    @foreach ($cohorts as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            @if ($filtered)
                <flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </x-ui.toolbar>

        @if ($mentees->isEmpty())
            @if ($filtered)
                <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching mentees')" :description="__('Try a different search or clear the filters.')" />
            @else
                <x-ui.empty-state icon="user-group" :heading="__('No mentees assigned')" :description="__('Mentees assigned to you by an administrator will appear here.')" />
            @endif
        @else
            <x-ui.table :caption="__('Mentees')">
                <x-slot:head>
                    <x-ui.table.th sortable="name" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Mentee') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Cohort') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Mentored since') }}</x-ui.table.th>
                    <x-ui.table.th align="end" sortable="goals" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Open goals') }}</x-ui.table.th>
                    <x-ui.table.th sortable="report" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Last weekly report') }}</x-ui.table.th>
                </x-slot:head>

                @foreach ($mentees as $mentee)
                    <tr wire:key="mentee-{{ $mentee->id }}">
                        <x-ui.table.td>
                            <a href="{{ route('mentees.show', $mentee) }}" wire:navigate class="group flex items-center gap-3">
                                <flux:avatar size="xs" :name="$mentee->name" :initials="$mentee->initials()" />
                                <span class="font-medium text-zinc-900 group-hover:underline dark:text-white">{{ $mentee->name }}</span>
                            </a>
                        </x-ui.table.td>
                        <x-ui.table.td>{{ $mentee->cohort?->name ?? '—' }}</x-ui.table.td>
                        <x-ui.table.td class="text-zinc-500">{{ $mentee->activeMentorship->started_at->isoFormat('ll') }}</x-ui.table.td>
                        <x-ui.table.td align="end" class="tabular-nums">{{ $mentee->open_goals_count }}</x-ui.table.td>
                        <x-ui.table.td>
                            @if ($mentee->last_report_week)
                                <span class="text-zinc-500">{{ __('Week of :date', ['date' => \Illuminate\Support\Carbon::parse($mentee->last_report_week)->isoFormat('ll')]) }}</span>
                                @if ($mentee->pending_reports_count)
                                    <flux:badge size="sm" color="amber" class="ms-2">{{ trans_choice(':count to review|:count to review', $mentee->pending_reports_count) }}</flux:badge>
                                @endif
                            @else
                                <span class="text-zinc-400">{{ __('None yet') }}</span>
                            @endif
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>

            <x-ui.pagination :paginator="$mentees" />
        @endif
    </x-ui.panel>
</div>
