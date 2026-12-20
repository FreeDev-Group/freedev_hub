{{-- Phase 11: onboarding, engagement, plans, meetings and cohort objectives (administrators). --}}
<div class="mt-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
    <x-ui.stat :label="__('Onboarding in progress')" :value="$mentorship11['onboarding']['in_progress']" icon="list-bullet" :hint="trans_choice(':count delayed|:count delayed', $mentorship11['onboarding']['delayed'])" />
    <x-ui.stat :label="__('Onboarding completed')" :value="$mentorship11['onboarding']['completed']" icon="check-circle" :hint="__('Since tracking started')" />
    <x-ui.stat :label="__('Active development plans')" :value="(int) ($mentorship11['plans'][\App\Enums\PlanStatus::Active->value] ?? 0)" icon="map"
        :hint="__(':draft draft · :completed completed', ['draft' => (int) ($mentorship11['plans'][\App\Enums\PlanStatus::Draft->value] ?? 0), 'completed' => (int) ($mentorship11['plans'][\App\Enums\PlanStatus::Completed->value] ?? 0)])" />
    <x-ui.stat :label="__('Meetings in the next 7 days')" :value="$mentorship11['meetingsThisWeek']" icon="calendar-days" />
</div>

<div class="mt-6 grid gap-6 lg:grid-cols-2">
    <x-ui.panel :heading="__('Mentee engagement')" :description="__('Unresolved follow-up alerts by status.')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('engagement.index')" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        <dl class="grid grid-cols-3 divide-x divide-zinc-100 border-b border-zinc-200 text-center dark:divide-zinc-800 dark:border-zinc-800">
            @foreach ([\App\Enums\EngagementStatus::NeedsAttention, \App\Enums\EngagementStatus::FollowUpRequired, \App\Enums\EngagementStatus::Inactive] as $s)
                <div class="px-3 py-3"><dt class="text-xs text-zinc-500">{{ $s->label() }}</dt><dd class="mt-1 text-lg font-semibold tabular-nums text-zinc-900 dark:text-white">{{ (int) ($mentorship11['alerts'][$s->value] ?? 0) }}</dd></div>
            @endforeach
        </dl>
        @if ($mentorship11['followUp']->isEmpty())
            <x-ui.empty-state icon="heart" :heading="__('No mentee requires a follow-up')" :description="__('Mentees flagged as requiring a follow-up or inactive appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['followUp'] as $alert)
                    <li class="flex items-center justify-between gap-3 px-5 py-2.5 text-sm">
                        <a href="{{ route('engagement.index', ['mentee' => $alert->mentee_id]) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $alert->mentee->name }}</a>
                        <x-ui.badge :value="$alert->status" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Upcoming mentorship meetings')" :padded="false">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('meetings.index', ['scope' => 'all'])" wire:navigate>{{ __('Open') }}</flux:button></x-slot:actions>
        @if ($mentorship11['meetings']->isEmpty())
            <x-ui.empty-state icon="calendar-days" :heading="__('No upcoming meeting')" :description="__('Meetings scheduled by mentors appear here.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['meetings'] as $meeting)
                    <li class="px-5 py-2.5 text-sm">
                        <a href="{{ route('meetings.show', $meeting) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $meeting->title }}</a>
                        <div class="text-xs text-zinc-500">{{ \App\Support\UserTime::range($meeting->starts_at, $meeting->ends_at, auth()->user()) }} · {{ $meeting->organizer->name }} · {{ trans_choice(':count participant|:count participants', $meeting->participants_count) }}</div>
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>

    <x-ui.panel :heading="__('Cohort objectives')" :description="__('Active objectives and collective progress.')" :padded="false" class="lg:col-span-2">
        <x-slot:actions><flux:button size="sm" variant="ghost" :href="route('cohort-objectives.index')" wire:navigate>{{ __('Compare cohorts') }}</flux:button></x-slot:actions>
        @if ($mentorship11['objectives']->isEmpty())
            <x-ui.empty-state icon="trophy" :heading="__('No active cohort objective')" :description="__('Define collective objectives for your cohorts.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($mentorship11['objectives'] as $objective)
                    <li class="flex flex-col gap-2 px-5 py-2.5 text-sm sm:flex-row sm:items-center sm:gap-4">
                        <div class="min-w-0 flex-1">
                            <a href="{{ route('cohort-objectives.show', $objective) }}" wire:navigate class="font-medium text-zinc-900 hover:underline dark:text-white">{{ $objective->title }}</a>
                            <div class="text-xs text-zinc-500">{{ $objective->cohort->name }} @if ($objective->due_on) · {{ __('Due :date', ['date' => $objective->due_on->isoFormat('ll')]) }} @endif</div>
                        </div>
                        <x-ui.progress class="sm:w-48" :value="$mentorship11['objectiveProgress'][$objective->id]['percent']" :label="__('Cohort progress')" />
                    </li>
                @endforeach
            </ul>
        @endif
    </x-ui.panel>
</div>
