{{-- Phase 11: onboarding checklist, development plan, meetings and follow-up actions (mentees). --}}
<div class="mt-6 grid gap-6 lg:grid-cols-2">
    @if ($mentorship11['checklist'])
        @php($checklist = $mentorship11['checklist'])
        <x-ui.panel :heading="__('My onboarding')" :padded="false" class="lg:col-span-2">
            <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('mentees.show', ['mentee' => auth()->user(), 'tab' => 'onboarding'])" wire:navigate>{{ __('Open checklist') }}</flux:button></x-slot:actions>
            <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-800"><x-ui.progress :value="$checklist['percent']" :label="__('Onboarding progress')" /></div>
            <ul class="grid gap-x-6 px-5 py-3 sm:grid-cols-2">
                @foreach ($checklist['rows'] as $row)
                    @continue(! $row['applicable'])
                    <li class="flex items-center gap-2 py-1 text-sm">
                        <flux:icon :icon="$row['done'] ? 'check-circle' : 'minus-circle'" variant="micro" @class(['text-emerald-500' => $row['done'], 'text-zinc-300 dark:text-zinc-600' => ! $row['done']]) />
                        <span @class(['text-zinc-500 line-through' => $row['done'], 'text-zinc-900 dark:text-white' => ! $row['done']])>{{ __($row['step']->title) }}</span>
                    </li>
                @endforeach
                <li class="flex items-center gap-2 py-1 text-sm">
                    <flux:icon icon="minus-circle" variant="micro" class="text-zinc-300 dark:text-zinc-600" />
                    <span class="text-zinc-900 dark:text-white">{{ __('Mentor onboarding approval') }}</span>
                </li>
            </ul>
        </x-ui.panel>
    @endif

    <x-ui.panel :heading="__('My development plan')" :description="__('Progress from validated work and mentor assessments.')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('plans.index')" wire:navigate>{{ __('All plans') }}</flux:button></x-slot:actions>
        @if (! $mentorship11['plan'])
            <x-ui.empty-state icon="map" :heading="__('No active development plan')" :description="__('Your mentor will share your development plan here.')" />
        @else
            <div class="px-5 py-4">
                <a href="{{ route('plans.show', $mentorship11['plan']) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $mentorship11['plan']->title }}</a>
                <x-ui.progress class="mt-2" :value="$mentorship11['planProgress']['percent']" :label="__('Validated progress')" tone="success" />
                <flux:text size="sm" class="mt-1">{{ __(':done of :total items completed', ['done' => $mentorship11['planProgress']['done'], 'total' => $mentorship11['planProgress']['total']]) }}
                    @if ($mentorship11['plan']->target_on) · {{ __('Target :date', ['date' => $mentorship11['plan']->target_on->isoFormat('ll')]) }} @endif</flux:text>
            </div>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Upcoming meetings')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('meetings.index')" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['meetings']->isEmpty())
            <x-ui.empty-state icon="calendar-days" :heading="__('No upcoming meeting')" :description="__('Meetings your mentor schedules with you appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['meetings'] as $meeting)
                    <li class="px-5 py-2.5 text-sm">
                        <a href="{{ route('meetings.show', $meeting) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $meeting->title }}</a>
                        <div class="text-xs text-zinc-500">{{ \App\Support\UserTime::range($meeting->starts_at, $meeting->ends_at, auth()->user()) }} · {{ $meeting->organizer->name }}</div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('My follow-up actions')" :padded="false" class="lg:col-span-2">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('meetings.index', ['tab' => 'actions'])" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['actions']->isEmpty())
            <x-ui.empty-state icon="clipboard-document-check" :heading="__('No follow-up action')" :description="__('Actions assigned to you in published meeting reports appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['actions'] as $item)
                    <li class="flex items-center justify-between gap-3 px-5 py-2.5 text-sm">
                        <div class="min-w-0">
                            <span class="font-medium text-zinc-900 dark:text-white">{{ $item->title }}</span>
                            <div class="text-xs text-zinc-500">{{ $item->meeting->title }} @if ($item->due_on) · {{ __('Due :date', ['date' => $item->due_on->isoFormat('ll')]) }} @endif</div>
                        </div>
                        @if ($item->isOverdue())<flux:badge size="sm" color="red">{{ __('Overdue') }}</flux:badge>@else<x-ui.badge :value="$item->status" />@endif
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>
