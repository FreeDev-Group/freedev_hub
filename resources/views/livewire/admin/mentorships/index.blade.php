<div>
    <x-ui.page-header :heading="__('Mentorships')" :description="__('Who mentors whom, with the full assignment history.')">
        <x-slot:actions>
            <flux:button variant="primary" icon="plus" wire:click="openAssign">{{ __('Assign mentor') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    @if ($unassigned->isNotEmpty())
        <flux:callout icon="exclamation-triangle" color="amber" class="mb-6">
            <flux:callout.heading>{{ trans_choice(':count active mentee has no mentor|:count active mentees have no mentor', $unassigned->count()) }}</flux:callout.heading>
            <flux:callout.text>
                <span class="flex flex-wrap gap-1.5 pt-1">
                    @foreach ($unassigned->take(8) as $mentee)
                        <flux:button size="xs" variant="filled" wire:click="openAssign({{ $mentee->id }})" wire:key="unassigned-{{ $mentee->id }}">{{ $mentee->name }}</flux:button>
                    @endforeach
                    @if ($unassigned->count() > 8)
                        <span class="self-center text-xs">{{ __('+:count more', ['count' => $unassigned->count() - 8]) }}</span>
                    @endif
                </span>
            </flux:callout.text>
        </flux:callout>
    @endif

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" :aria-label="__('View')">
                <flux:radio value="active" :label="__('Active')" />
                <flux:radio value="history" :label="__('History')" />
            </flux:radio.group>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search mentor or mentee')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="cohort" class="sm:max-w-44" :aria-label="__('Cohort')">
                <flux:select.option value="">{{ __('All cohorts') }}</flux:select.option>
                @foreach ($cohorts as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
        </x-ui.toolbar>

        @if ($mentorships->isEmpty())
            @if ($tab === 'history')
                <x-ui.empty-state icon="clock" :heading="__('No past mentorships')" :description="__('Ended and reassigned mentorships are kept here.')" />
            @else
                <x-ui.empty-state icon="link" :heading="__('No active mentorships')" :description="__('Assign a mentor to each mentee to start tracking their progress.')" />
            @endif
        @else
            <x-ui.table :caption="__('Mentorships')" wire:loading.class="opacity-60">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Mentee') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Mentor') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Cohort') }}</x-ui.table.th>
                    <x-ui.table.th sortable="since" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Since') }}</x-ui.table.th>
                    @if ($tab === 'history')
                        <x-ui.table.th sortable="ended" :sort-by="$sortBy" :sort-direction="$sortDirection">{{ __('Ended') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Reason') }}</x-ui.table.th>
                    @else
                        <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                    @endif
                </x-slot:head>

                @foreach ($mentorships as $mentorship)
                    <tr wire:key="mentorship-{{ $mentorship->id }}">
                        <x-ui.table.td>
                            <flux:link :href="route('mentees.show', $mentorship->mentee)" wire:navigate variant="ghost" class="font-medium">{{ $mentorship->mentee->name }}</flux:link>
                        </x-ui.table.td>
                        <x-ui.table.td>{{ $mentorship->mentor->name }}</x-ui.table.td>
                        <x-ui.table.td>{{ $mentorship->mentee->cohort?->name ?? '—' }}</x-ui.table.td>
                        <x-ui.table.td class="text-zinc-500">{{ $mentorship->started_at->isoFormat('ll') }}</x-ui.table.td>
                        @if ($tab === 'history')
                            <x-ui.table.td class="text-zinc-500">{{ $mentorship->ended_at->isoFormat('ll') }}</x-ui.table.td>
                            <x-ui.table.td class="max-w-xs truncate text-zinc-500" :title="$mentorship->end_reason">{{ $mentorship->end_reason }}</x-ui.table.td>
                        @else
                            <x-ui.table.td align="end">
                                <flux:dropdown position="bottom" align="end">
                                    <flux:button variant="ghost" size="sm" icon="ellipsis-horizontal" :aria-label="__('Actions for :name', ['name' => $mentorship->mentee->name])" />
                                    <flux:menu>
                                        <flux:menu.item icon="arrows-right-left" wire:click="openAssign({{ $mentorship->mentee_id }})">{{ __('Reassign') }}</flux:menu.item>
                                        <flux:menu.separator />
                                        <flux:menu.item icon="x-circle" variant="danger" wire:click="confirmEnd({{ $mentorship->id }})">{{ __('End mentorship') }}</flux:menu.item>
                                    </flux:menu>
                                </flux:dropdown>
                            </x-ui.table.td>
                        @endif
                    </tr>
                @endforeach
            </x-ui.table>

            <x-ui.pagination :paginator="$mentorships" />
        @endif
    </x-ui.panel>

    <flux:modal name="assign-mentor" class="w-full max-w-lg">
        <form wire:submit="assign" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('Assign mentor') }}</flux:heading>
                <flux:text class="mt-1">{{ __('A mentee has one active mentor. Reassigning ends the current mentorship and keeps it in the history.') }}</flux:text>
            </div>

            <flux:select wire:model="mentee_id" :label="__('Mentee')">
                <flux:select.option value="">{{ __('Select a mentee') }}</flux:select.option>
                @foreach ($mentees as $option)
                    <flux:select.option :value="$option->id">
                        {{ $option->name }}{{ $option->activeMentorship ? ' — '.__('currently :name', ['name' => $option->activeMentorship->mentor->name]) : '' }}
                    </flux:select.option>
                @endforeach
            </flux:select>

            <flux:select wire:model="mentor_id" :label="__('Mentor')">
                <flux:select.option value="">{{ __('Select a mentor') }}</flux:select.option>
                @foreach ($mentors as $option)
                    <flux:select.option :value="$option->id">
                        {{ $option->name }} ({{ trans_choice(':count mentee|:count mentees', $option->active_mentees_count) }})
                    </flux:select.option>
                @endforeach
            </flux:select>

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Assign') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="end-mentorship" class="w-full max-w-md">
        <form wire:submit="end" class="space-y-5">
            <div>
                <flux:heading size="lg">{{ __('End mentorship?') }}</flux:heading>
                @if ($ending)
                    <flux:text class="mt-2">{{ __(':mentor will no longer mentor :mentee. The record stays in the history.', ['mentor' => $ending->mentor->name, 'mentee' => $ending->mentee->name]) }}</flux:text>
                @endif
            </div>

            <flux:input wire:model="reason" :label="__('Reason')" required />

            <div class="flex justify-end gap-2">
                <flux:modal.close>
                    <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                </flux:modal.close>
                <flux:button variant="danger" type="submit">{{ __('End mentorship') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
