<x-layouts::app :title="__('Dashboard')">
    <x-ui.page-header :heading="__('Welcome back, :name', ['name' => Str::before(auth()->user()->name, ' ')])" :description="__('Your mentees, reviews and evaluations at a glance.')" />

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.panel :heading="__('Assigned mentees')" :padded="false">
            @if ($menteeCount)
                <x-slot:actions>
                    <flux:link :href="route('mentees.index')" wire:navigate class="text-sm">{{ __('View all (:count)', ['count' => $menteeCount]) }}</flux:link>
                </x-slot:actions>
            @endif

            @if ($mentees->isEmpty())
                <x-ui.empty-state icon="user-group" :heading="__('No mentees assigned')" :description="__('Mentees assigned to you by an administrator will appear here.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($mentees as $mentee)
                        @php($stats = $progression[$mentee->id] ?? null)
                        <li>
                            <a href="{{ route('progress.show', $mentee) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <flux:avatar size="xs" :name="$mentee->name" :initials="$mentee->initials()" />
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $mentee->name }}</div>
                                    <div class="truncate text-xs text-zinc-500">
                                        {{ trans_choice(':count validated task|:count validated tasks', $stats['tasks'] ?? 0) }} · {{ __('Training :done/:total', ['done' => $stats['trainings'] ?? 0, 'total' => $stats['trainings_total'] ?? 0]) }}
                                    </div>
                                </div>
                                @if (($stats['blocked'] ?? 0) > 0)
                                    <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('Blocked') }}</flux:badge>
                                @elseif (($stats['overdue'] ?? 0) > 0)
                                    <flux:badge size="sm" color="amber">{{ __('Overdue') }}</flux:badge>
                                @endif
                                <span class="w-14 text-end text-xs tabular-nums text-zinc-500" title="{{ __('Latest published score') }}">{{ $stats['latest_score'] ?? '—' }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Pending reviews')" :padded="false">
            @if ($pendingReviewCount)
                <x-slot:actions>
                    <flux:link :href="route('reviews.index')" wire:navigate class="text-sm">{{ __('View all (:count)', ['count' => $pendingReviewCount]) }}</flux:link>
                </x-slot:actions>
            @endif
            @if ($pendingReviews->isEmpty())
                <x-ui.empty-state icon="check-badge" :heading="__('Nothing to review')" :description="__('Tasks and training submitted by your mentees will wait here for validation.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($pendingReviews as $submission)
                        <li>
                            <a href="{{ route('reviews.show', $submission) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $submission->submittable->reviewTitle() }}</div>
                                    <div class="truncate text-xs text-zinc-500">{{ $submission->submitter->name }} · {{ $submission->submittable->reviewContext() }}</div>
                                </div>
                                <span class="shrink-0 text-xs text-zinc-500">{{ $submission->submitted_at->diffForHumans() }}</span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Overdue tasks and blockers')" :padded="false">
            @if ($attentionTasks->isEmpty())
                <x-ui.empty-state icon="check-circle" :heading="__('Nothing blocked or overdue')" :description="__('Blocked and overdue tasks in projects you lead appear here.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($attentionTasks as $task)
                        <li>
                            <a href="{{ route('projects.show', $task->project_id) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $task->title }}</div>
                                    <div class="truncate text-xs text-zinc-500">{{ $task->project->name }} · {{ $task->assignees->pluck('name')->join(', ') ?: __('Unassigned') }}</div>
                                </div>
                                @if ($task->isBlocked())
                                    <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('Blocked') }}</flux:badge>
                                @else
                                    <flux:badge size="sm" color="amber">{{ __('Due :date', ['date' => $task->due_on->isoFormat('ll')]) }}</flux:badge>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Pending project evaluations')" :padded="false">
            @if ($pendingEvaluations->isNotEmpty())
                <x-slot:actions>
                    <flux:link :href="route('evaluations.index')" wire:navigate class="text-sm">{{ __('View all') }}</flux:link>
                </x-slot:actions>
            @endif
            @if ($pendingEvaluations->isEmpty())
                <x-ui.empty-state icon="clipboard-document-check" :heading="__('No evaluations pending')" :description="__('Mentees of completed projects you lead will wait here for their evaluation.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($pendingEvaluations as ['project' => $project, 'mentee' => $mentee, 'evaluation' => $evaluation])
                        <li>
                            <a href="{{ $evaluation ? route('evaluations.show', $evaluation) : route('projects.show', ['project' => $project, 'tab' => 'evaluations']) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $mentee->name }}</div>
                                    <div class="truncate text-xs text-zinc-500">{{ $project->name }}</div>
                                </div>
                                @if ($evaluation)
                                    <x-ui.badge :value="$evaluation->status" />
                                @else
                                    <flux:badge size="sm">{{ __('Not started') }}</flux:badge>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        @feature('weekly_reports')
        <x-ui.panel :heading="__('Weekly reports awaiting feedback')" :padded="false" class="lg:col-span-2">
            @if ($pendingReports->isEmpty())
                <x-ui.empty-state icon="document-text" :heading="__('You are all caught up')" :description="__('Weekly reports submitted by your mentees will wait here for your feedback.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($pendingReports as $report)
                        <li>
                            <a href="{{ route('mentees.show', $report->mentee) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $report->mentee->name }}</div>
                                    <div class="text-xs text-zinc-500">{{ __('Week of :date', ['date' => $report->week_start->isoFormat('ll')]) }}</div>
                                </div>
                                @if ($report->blockers)
                                    <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('Blocker') }}</flux:badge>
                                @endif
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>
        @endfeature
    </div>

    @include('dashboard.partials.mentorship-mentor')
</x-layouts::app>
