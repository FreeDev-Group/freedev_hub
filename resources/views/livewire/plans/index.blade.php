<div>
    <x-ui.page-header :heading="$isMentee ? __('My development plans') : __('Development plans')"
        :description="$isMentee ? __('Plans shared by your mentor, with progress from validated work.') : __('Individual development plans of the mentees you follow. Create plans from a mentee’s profile.')" />

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="$isMentee ? __('Search plans') : __('Search plans or mentees')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="status" class="sm:max-w-40" :aria-label="__('Status')">
                <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                @foreach ($statuses as $option)
                    @continue($isMentee && $option === \App\Enums\PlanStatus::Draft)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            @if ($cohorts->count() > 1)
                <flux:select wire:model.live="cohort" class="sm:max-w-44" :aria-label="__('Cohort')">
                    <flux:select.option value="">{{ __('All cohorts') }}</flux:select.option>
                    @foreach ($cohorts as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            @endif
            <flux:select wire:model.live="sort" class="sm:max-w-44" :aria-label="__('Sort')">
                <flux:select.option value="updated">{{ __('Recently updated') }}</flux:select.option>
                <flux:select.option value="target">{{ __('Target date') }}</flux:select.option>
            </flux:select>
            @if ($filtered)
                <flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </x-ui.toolbar>

        <div wire:loading.delay.class="opacity-60">
        @if ($plans->isEmpty())
            <x-ui.empty-state icon="map" :heading="$filtered ? __('No matching plans') : __('No development plan yet')"
                :description="$filtered ? __('Try a different search or clear the filters.') : ($isMentee ? __('Your mentor will share your development plan here.') : __('Open a mentee’s profile → Development plans to create one.'))" />
        @else
            <x-ui.table :caption="__('Development plans')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Plan') }}</x-ui.table.th>
                    @unless ($isMentee)<x-ui.table.th>{{ __('Mentee') }}</x-ui.table.th>@endunless
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th class="hidden md:table-cell">{{ __('Target date') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Validated progress') }}</x-ui.table.th>
                </x-slot:head>
                @foreach ($plans as $plan)
                    <tr wire:key="plan-{{ $plan->id }}">
                        <x-ui.table.td><a href="{{ route('plans.show', $plan) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $plan->title }}</a></x-ui.table.td>
                        @unless ($isMentee)
                            <x-ui.table.td>{{ $plan->mentee->name }}<span class="block text-xs text-zinc-500">{{ $plan->mentee->cohort?->name }}</span></x-ui.table.td>
                        @endunless
                        <x-ui.table.td><x-ui.badge :value="$plan->status" /></x-ui.table.td>
                        <x-ui.table.td class="hidden md:table-cell">
                            {{ $plan->target_on?->isoFormat('ll') ?? '—' }}
                            @if ($plan->isOverdue())<flux:badge size="sm" color="red" class="ms-1">{{ __('Overdue') }}</flux:badge>@endif
                        </x-ui.table.td>
                        <x-ui.table.td class="w-48"><x-ui.progress :value="$progress[$plan->id]['percent']" :label="__('Validated progress')" /></x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
            <x-ui.pagination :paginator="$plans" />
        @endif
        </div>
    </x-ui.panel>
</div>
