<div>
    <x-ui.page-header :heading="__('Engagement')" :description="__('Follow-up signals from platform activity. They are not competency or performance scores, and GitHub activity is not used.')" />

    <div class="mb-6 grid gap-4 sm:grid-cols-2 lg:grid-cols-4">
        @foreach ($statuses as $s)
            <button type="button" wire:click="$set('status', '{{ $status === $s->value ? '' : $s->value }}')" class="text-start" aria-pressed="{{ $status === $s->value ? 'true' : 'false' }}">
                <x-ui.stat :label="$s->label()" :value="$counts[$s->value]" @class(['ring-2 ring-accent' => $status === $s->value]) />
            </button>
        @endforeach
    </div>

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search mentees')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="status" class="sm:max-w-48" :aria-label="__('Status')">
                <flux:select.option value="">{{ __('All statuses') }}</flux:select.option>
                @foreach ($statuses as $s)<flux:select.option :value="$s->value">{{ $s->label() }}</flux:select.option>@endforeach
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
        @if ($rows->isEmpty())
            <x-ui.empty-state icon="heart" :heading="$filtered ? __('No matching mentees') : __('No mentee to follow')" :description="$filtered ? __('Try a different search or clear the filters.') : __('Activated mentees with an active mentor appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($rows as $m)
                    @php($res = $results[$m->id])
                    @php($alert = $alerts->get($m->id))
                    <li class="px-5 py-4" wire:key="engagement-{{ $m->id }}">
                        <div class="flex flex-col gap-3 sm:flex-row sm:items-start">
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <a href="{{ route('mentees.show', $m) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $m->name }}</a>
                                    <x-ui.badge :value="$res['status']" />
                                    @if ($alert)<x-ui.badge :value="$alert->state" />@endif
                                </div>
                                <flux:text size="sm" class="mt-0.5">
                                    {{ $m->cohort?->name ?? __('No cohort') }}
                                    @if ($monitors) · {{ __('Mentor: :name', ['name' => $m->activeMentorship?->mentor?->name]) }} @endif
                                    · {{ __('Last activity :time', ['time' => $res['last_activity_at']?->diffForHumans() ?? '—']) }}
                                </flux:text>
                                @php($signals = collect($res['indicators'])->where('triggered', true))
                                @if ($signals->isNotEmpty())
                                    <div class="mt-2 flex flex-wrap gap-1.5">
                                        @foreach ($signals as $signal)
                                            <flux:tooltip :content="$signal['label'].': '.$signal['value']"><flux:badge size="sm" color="amber">{{ $signal['summary'] }}</flux:badge></flux:tooltip>
                                        @endforeach
                                    </div>
                                @endif
                            </div>
                            <div class="flex shrink-0 flex-wrap gap-2">
                                @if ($alert?->state === \App\Enums\AlertState::Open)
                                    <flux:button size="sm" wire:click="acknowledge({{ $alert->id }})">{{ __('Acknowledge') }}</flux:button>
                                @endif
                                @if ($alert)
                                    <flux:button size="sm" variant="primary" wire:click="openResolve({{ $alert->id }})">{{ __('Resolve') }}</flux:button>
                                @endif
                                <flux:button size="sm" variant="ghost" icon="clock" wire:click="showHistory({{ $m->id }})">{{ __('History') }}</flux:button>
                            </div>
                        </div>
                    </li>
                @endforeach
            </ul>
            <x-ui.pagination :paginator="$rows" />
        @endif
        </div>
    </x-ui.panel>

    <flux:modal name="resolve-alert" class="w-full max-w-md">
        <form wire:submit="resolve" class="space-y-5">
            <flux:heading size="lg">{{ __('Resolve the alert') }}</flux:heading>
            <flux:textarea wire:model="note" :label="__('Follow-up note')" rows="4" required :description="__('What was done? The note is kept in the mentee’s follow-up history.')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Resolve') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    @if ($openHistoryOnLoad)<div wire:init="showHistory({{ $historyMentee->id }})"></div>@endif

    <flux:modal name="engagement-history" flyout class="w-full md:w-[32rem]" @close="$wire.closeHistory()">
        @if ($historyMentee)
            <div class="space-y-5">
                <flux:heading size="lg">{{ __('Follow-up history · :name', ['name' => $historyMentee->name]) }}</flux:heading>
                @php($current = $results[$historyMentee->id] ?? null)
                @if ($current && $current['status'])
                    <div>
                        <flux:text size="sm" class="mb-2 font-medium">{{ __('Current indicators') }}</flux:text>
                        <dl class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 text-sm dark:divide-zinc-800 dark:border-zinc-700">
                            @foreach ($current['indicators'] as $i)
                                <div class="flex items-center justify-between gap-3 px-3 py-2">
                                    <dt @class(['text-zinc-600 dark:text-zinc-300', 'font-medium text-amber-700 dark:text-amber-400' => $i['triggered']])>{{ $i['label'] }}</dt>
                                    <dd class="tabular-nums text-zinc-900 dark:text-white">{{ $i['value'] }}</dd>
                                </div>
                            @endforeach
                        </dl>
                    </div>
                @endif
                @if ($history->isEmpty())
                    <flux:text size="sm">{{ __('No alert has been raised for this mentee.') }}</flux:text>
                @else
                    <ol class="space-y-4 text-sm">
                        @foreach ($history as $entry)
                            <li wire:key="h-{{ $entry->id }}" class="rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                                <div class="flex flex-wrap items-center gap-2"><x-ui.badge :value="$entry->status" /><x-ui.badge :value="$entry->state" /><span class="text-xs text-zinc-500">{{ $entry->detected_at->isoFormat('ll') }}</span></div>
                                <flux:text size="sm" class="mt-1">{{ collect($entry->indicators)->where('triggered', true)->map(fn ($i) => \App\Services\Mentorship\EngagementMonitor::label($i['key']).' ('.$i['value'].')')->implode(' · ') }}</flux:text>
                                @if ($entry->acknowledged_at)<flux:text size="sm" class="mt-1 text-zinc-500">{{ __('Acknowledged :date by :name', ['date' => $entry->acknowledged_at->isoFormat('ll'), 'name' => $entry->acknowledger?->name ?? '—']) }}</flux:text>@endif
                                @if ($entry->resolved_at)
                                    <flux:text size="sm" class="mt-1 text-zinc-500">{{ $entry->resolver ? __('Resolved :date by :name', ['date' => $entry->resolved_at->isoFormat('ll'), 'name' => $entry->resolver->name]) : __('Resolved automatically :date: indicators back to normal', ['date' => $entry->resolved_at->isoFormat('ll')]) }}</flux:text>
                                    @if ($entry->resolution_note)<flux:text size="sm" class="mt-1 whitespace-pre-line">{{ $entry->resolution_note }}</flux:text>@endif
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </div>
        @endif
    </flux:modal>
</div>
