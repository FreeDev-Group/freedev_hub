{{-- Phase 11: onboarding, plans, meetings, follow-up actions, engagement and cohort objectives (mentors). --}}
<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <x-ui.panel :heading="__('Mentees requiring attention')" :description="__('Engagement signals from platform activity — not performance scores.')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('engagement.index')" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['attention']->isEmpty())
            <x-ui.empty-state icon="heart" :heading="__('Everyone is on track')" :description="__('Mentees with missing reports, overdue work, blockers or no recent activity appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['attention'] as $m)
                    @php($res = $mentorship11['engagement'][$m->id])
                    <li class="px-5 py-2.5 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <a href="{{ route('engagement.index', ['mentee' => $m->id]) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $m->name }}</a>
                            <x-ui.badge :value="$res['status']" />
                        </div>
                        <div class="mt-0.5 text-xs text-zinc-500">{{ collect($res['indicators'])->where('triggered', true)->pluck('summary')->implode(' · ') }}</div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Mentees currently onboarding')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('onboarding.index')" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['onboarding']->isEmpty())
            <x-ui.empty-state icon="list-bullet" :heading="__('No onboarding in progress')" :description="__('New mentees appear here until you approve their onboarding.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['onboarding'] as $row)
                    <li class="flex items-center gap-4 px-5 py-2.5 text-sm">
                        <a href="{{ route('mentees.show', ['mentee' => $row['mentee'], 'tab' => 'onboarding']) }}" wire:navigate class="min-w-0 flex-1 truncate font-medium text-zinc-900 hover:underline dark:text-white">{{ $row['mentee']->name }}</a>
                        @if ($row['ready'])<flux:badge size="sm" color="amber">{{ __('Ready for approval') }}</flux:badge>@endif
                        <x-ui.progress class="w-40" :value="$row['percent']" :label="__('Onboarding progress')" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Upcoming meetings')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('meetings.index')" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['meetings']->isEmpty())
            <x-ui.empty-state icon="calendar-days" :heading="__('No upcoming meeting')" :description="__('Schedule one-on-one or group meetings with your mentees.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['meetings'] as $meeting)
                    <li class="px-5 py-2.5 text-sm">
                        <a href="{{ route('meetings.show', $meeting) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $meeting->title }}</a>
                        <div class="text-xs text-zinc-500">{{ \App\Support\UserTime::range($meeting->starts_at, $meeting->ends_at, auth()->user()) }} · {{ $meeting->participants->pluck('name')->take(3)->implode(', ') }}</div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Pending follow-up actions')" :padded="false">
        @if ($mentorship11['actions']->isEmpty())
            <x-ui.empty-state icon="clipboard-document-check" :heading="__('No pending follow-up action')" :description="__('Actions from your meeting reports appear here until they are completed.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['actions'] as $item)
                    <li class="px-5 py-2.5 text-sm">
                        <div class="flex items-center justify-between gap-3">
                            <a href="{{ route('meetings.show', $item->meeting_id) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $item->title }}</a>
                            @if ($item->isOverdue())<flux:badge size="sm" color="red">{{ __('Overdue') }}</flux:badge>@endif
                        </div>
                        <div class="text-xs text-zinc-500">{{ $item->assignee->name }} · {{ $item->meeting->title }} @if ($item->due_on) · {{ __('Due :date', ['date' => $item->due_on->isoFormat('ll')]) }} @endif</div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Active development plans')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('plans.index', ['status' => 'active'])" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['plans']->isEmpty())
            <x-ui.empty-state icon="map" :heading="__('No active development plan')" :description="__('Create plans from a mentee’s profile.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['plans'] as $plan)
                    <li class="flex items-center gap-4 px-5 py-2.5 text-sm">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('plans.show', $plan) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $plan->title }}</a>
                            <div class="text-xs text-zinc-500">{{ $plan->mentee->name }}</div>
                        </div>
                        <x-ui.progress class="w-40" :value="$mentorship11['planProgress'][$plan->id]['percent']" :label="__('Validated progress')" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Assigned cohort objectives')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('cohort-objectives.index')" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['objectives']->isEmpty())
            <x-ui.empty-state icon="trophy" :heading="__('No active cohort objective')" :description="__('Objectives of your cohorts appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['objectives'] as $objective)
                    <li class="flex items-center gap-4 px-5 py-2.5 text-sm">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('cohort-objectives.show', $objective) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $objective->title }}</a>
                            <div class="text-xs text-zinc-500">{{ $objective->cohort->name }}</div>
                        </div>
                        <x-ui.progress class="w-40" :value="$mentorship11['objectiveProgress'][$objective->id]['percent']" :label="__('Cohort progress')" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>
