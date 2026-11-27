<div>
    <x-ui.page-header :heading="__('Calendar')" :description="__('Deadlines, milestones and dates from your projects, training and mentorship.')" />

    <x-ui.panel :padded="false">
        <x-ui.toolbar class="sm:justify-between">
            <div class="flex items-center gap-2">
                <flux:button size="sm" wire:click="today">{{ __('Today') }}</flux:button>
                <flux:button size="sm" variant="ghost" square icon="chevron-left" wire:click="previous" :aria-label="__('Previous')" />
                <flux:button size="sm" variant="ghost" square icon="chevron-right" wire:click="next" :aria-label="__('Next')" />
                <flux:heading level="2" class="ms-1 capitalize" aria-live="polite">{{ $heading }}</flux:heading>
            </div>
            <div class="flex flex-wrap items-center gap-2">
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" icon="funnel" icon:trailing="chevron-down">
                        {{ $types ? trans_choice(':count type|:count types', count($types)) : __('All types') }}
                    </flux:button>
                    <flux:menu keep-open>
                        @foreach ($available as $key => $label)
                            <flux:menu.checkbox wire:model.live="types" :value="$key">{{ $label }}</flux:menu.checkbox>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
                <flux:radio.group wire:model.live="view" variant="segmented" size="sm" :aria-label="__('View')">
                    <flux:radio value="month" :label="__('Month')" />
                    <flux:radio value="week" :label="__('Week')" />
                    <flux:radio value="agenda" :label="__('Agenda')" />
                </flux:radio.group>
            </div>
        </x-ui.toolbar>

        <div wire:loading.class="opacity-60">
            @if ($view === 'agenda')
                @if ($total === 0)
                    <x-ui.empty-state icon="calendar" :heading="__('Nothing scheduled')" :description="__('No deadlines or dates in the next 30 days.')" />
                @else
                    <ol class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($events as $day => $dayEvents)
                            @php($d = \Carbon\CarbonImmutable::parse($day))
                            <li class="flex flex-col gap-2 px-5 py-3 sm:flex-row sm:gap-6" wire:key="agenda-{{ $day }}">
                                <div class="w-32 shrink-0 text-sm">
                                    <div @class(['font-medium', 'text-accent-content' => $d->isToday(), 'text-zinc-900 dark:text-white' => ! $d->isToday()])>{{ $d->isoFormat('ddd D MMM') }}</div>
                                    @if ($d->isToday())<div class="text-xs text-zinc-500">{{ __('Today') }}</div>@endif
                                </div>
                                <ul class="flex min-w-0 flex-1 flex-col gap-1.5">
                                    @foreach ($dayEvents as $event)
                                        <li>@include('livewire.calendar.event', ['event' => $event, 'compact' => false])</li>
                                    @endforeach
                                </ul>
                            </li>
                        @endforeach
                    </ol>
                @endif
            @else
                @php($days = collect(\Carbon\CarbonPeriod::create($from, $to))->map(fn ($d) => \Carbon\CarbonImmutable::instance($d)))
                <div class="grid grid-cols-7 border-b border-zinc-200 text-xs font-medium text-zinc-500 dark:border-zinc-800 dark:text-zinc-400" aria-hidden="true">
                    @foreach ($days->take(7) as $d)
                        <div class="px-2 py-2 text-center sm:text-start">{{ $d->isoFormat('dd') }}</div>
                    @endforeach
                </div>
                <div class="grid grid-cols-7 divide-x divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($days as $d)
                        @php($dayEvents = $events->get($d->toDateString(), collect()))
                        <div wire:key="day-{{ $d->toDateString() }}" @class([
                            'min-h-16 p-1.5 sm:min-h-28',
                            'bg-zinc-50/70 dark:bg-zinc-950/40' => $view === 'month' && ! $d->isSameMonth($current),
                            'sm:min-h-64' => $view === 'week',
                        ])>
                            <div class="mb-1 flex items-center justify-between">
                                <span @class([
                                    'flex size-6 items-center justify-center rounded-full text-xs',
                                    'bg-accent font-semibold text-white' => $d->isToday(),
                                    'text-zinc-400 dark:text-zinc-600' => ! $d->isToday() && $view === 'month' && ! $d->isSameMonth($current),
                                    'text-zinc-700 dark:text-zinc-300' => ! $d->isToday() && ($view === 'week' || $d->isSameMonth($current)),
                                ])><span class="sr-only">{{ $d->isoFormat('LL') }}</span><span aria-hidden="true">{{ $d->day }}</span></span>
                                @if ($dayEvents->isNotEmpty())
                                    <span class="text-[10px] text-zinc-400 sm:hidden">{{ $dayEvents->count() }}</span>
                                @endif
                            </div>
                            <ul class="hidden flex-col gap-1 sm:flex">
                                @foreach ($dayEvents->take($view === 'week' ? 12 : 3) as $event)
                                    <li>@include('livewire.calendar.event', ['event' => $event, 'compact' => true])</li>
                                @endforeach
                                @if ($dayEvents->count() > ($view === 'week' ? 12 : 3))
                                    <li>
                                        <button type="button" class="px-1 text-xs text-zinc-500 hover:text-zinc-900 dark:hover:text-white" wire:click="showDay('{{ $d->toDateString() }}')">
                                            {{ __('+:count more', ['count' => $dayEvents->count() - ($view === 'week' ? 12 : 3)]) }}
                                        </button>
                                    </li>
                                @endif
                            </ul>
                            @if ($dayEvents->isNotEmpty())
                                <button type="button" class="flex gap-0.5 sm:hidden" wire:click="showDay('{{ $d->toDateString() }}')" aria-label="{{ trans_choice(':count item on :date|:count items on :date', $dayEvents->count(), ['date' => $d->isoFormat('LL')]) }}">
                                    @foreach ($dayEvents->take(4) as $event)
                                        <span class="size-1.5 rounded-full {{ $colors[$event['type']] }}"></span>
                                    @endforeach
                                </button>
                            @endif
                        </div>
                    @endforeach
                </div>
                @if ($total === 0)
                    <flux:text class="px-5 py-3 text-center text-sm">{{ __('Nothing scheduled in this period.') }}</flux:text>
                @endif
            @endif
        </div>

        <div class="flex flex-wrap gap-x-4 gap-y-1 border-t border-zinc-200 px-5 py-3 text-xs text-zinc-500 dark:border-zinc-800 dark:text-zinc-400">
            @foreach ($available as $key => $label)
                <span class="inline-flex items-center gap-1.5"><span class="size-2 rounded-full {{ $colors[$key] }}"></span>{{ $label }}</span>
            @endforeach
        </div>
    </x-ui.panel>
</div>
