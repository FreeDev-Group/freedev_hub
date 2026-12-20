<x-layouts::app :title="__('Dashboard')">
    <x-ui.page-header :heading="__('Welcome back, :name', ['name' => Str::before(auth()->user()->name, ' ')])" :description="__('Your assignments, deadlines and feedback at a glance.')">
        <x-slot:actions>
            <flux:button icon="chart-bar" :href="route('progress.show')" wire:navigate>{{ __('My progress') }}</flux:button>
            <flux:button icon="identification" :href="route('mentees.show', auth()->user())" wire:navigate>{{ __('My profile') }}</flux:button>
            @feature('weekly_reports')
                <flux:button icon="document-text" :href="route('reports.index')" wire:navigate>{{ __('Weekly report') }}</flux:button>
            @endfeature
        </x-slot:actions>
    </x-ui.page-header>

    <div class="mb-6 flex items-center gap-3 rounded-xl border border-zinc-200 bg-white px-5 py-4 dark:border-zinc-800 dark:bg-zinc-900">
        @if ($mentor)
            <flux:avatar size="sm" :name="$mentor->name" :initials="$mentor->initials()" />
            <div class="text-sm">
                <div class="text-zinc-500 dark:text-zinc-400">{{ __('Your mentor') }}</div>
                <div class="font-medium text-zinc-900 dark:text-white">{{ $mentor->name }}</div>
            </div>
        @else
            <flux:icon.user-circle class="text-zinc-400" />
            <flux:text size="sm">{{ __('No mentor assigned yet. An administrator will pair you with a mentor.') }}</flux:text>
        @endif
        @if (auth()->user()->cohort)
            <flux:badge size="sm" class="ms-auto">{{ auth()->user()->cohort->name }}</flux:badge>
        @endif
    </div>

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.panel :heading="__('Current assignments')" :padded="false">
            @if ($tasks->isEmpty() && $trainings->isEmpty())
                <x-ui.empty-state icon="clipboard-document-list" :heading="__('No assignments yet')" :description="__('Tasks, projects and training assigned by your mentor will appear here.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($tasks as $task)
                        <li>
                            <a href="{{ route('projects.show', $task->project_id) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <flux:icon.check-circle variant="mini" class="shrink-0 text-zinc-400" />
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $task->title }}</div>
                                    <div class="truncate text-xs text-zinc-500">{{ $task->project->name }}</div>
                                </div>
                                @if ($task->isBlocked())
                                    <flux:badge size="sm" color="red" icon="exclamation-triangle">{{ __('Blocked') }}</flux:badge>
                                @elseif ($task->isOverdue())
                                    <flux:badge size="sm" color="red">{{ __('Overdue') }}</flux:badge>
                                @elseif ($task->due_on)
                                    <span class="hidden text-xs text-zinc-500 sm:inline">{{ __('Due :date', ['date' => $task->due_on->isoFormat('ll')]) }}</span>
                                @endif
                                <x-ui.badge :value="$task->status" />
                            </a>
                        </li>
                    @endforeach
                    @foreach ($trainings as $assignment)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <flux:icon.academic-cap variant="mini" class="shrink-0 text-zinc-400" />
                            <span class="min-w-0 flex-1 truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $assignment->training->title }}</span>
                            @if ($assignment->isOverdue())
                                <flux:badge size="sm" color="red">{{ __('Overdue') }}</flux:badge>
                            @elseif ($assignment->due_on)
                                <span class="hidden text-xs text-zinc-500 sm:inline">{{ __('Due :date', ['date' => $assignment->due_on->isoFormat('ll')]) }}</span>
                            @endif
                            <x-ui.badge :value="$assignment->status" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Development goals')" :padded="false">
            @if ($goals->isEmpty())
                <x-ui.empty-state icon="flag" :heading="__('No open goals')" :description="__('Goals set by your mentor will appear here.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($goals as $goal)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <span class="min-w-0 flex-1 truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $goal->title }}</span>
                            @if ($goal->isOverdue())
                                <flux:badge size="sm" color="red">{{ __('Overdue') }}</flux:badge>
                            @elseif ($goal->due_on)
                                <span class="text-xs text-zinc-500">{{ __('Due :date', ['date' => $goal->due_on->isoFormat('ll')]) }}</span>
                            @endif
                            <x-ui.badge :value="$goal->status" />
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Learning progress')" :description="__('Validated by your mentors.')">
            <div class="space-y-5">
                @foreach ([[__('Training'), $learning['trainings'], $learning['trainings_total']], [__('Tasks'), $learning['tasks'], $learning['tasks_total']]] as [$label, $done, $total])
                    <div>
                        <div class="mb-1.5 flex items-center justify-between text-sm">
                            <span class="text-zinc-700 dark:text-zinc-300">{{ $label }}</span>
                            <span class="tabular-nums text-zinc-500">{{ $done }} / {{ $total }}</span>
                        </div>
                        <flux:progress :value="$total ? round($done / $total * 100) : 0" color="green" />
                    </div>
                @endforeach
            </div>
        </x-ui.panel>

        <x-ui.panel :heading="__('Validated achievements')" :padded="false">
            @if ($achievements->isEmpty())
                <x-ui.empty-state icon="trophy" :heading="__('No achievements yet')" :description="__('Validated work, assessments and evaluations appear here.')" />
            @else
                <x-slot:actions>
                    <flux:link :href="route('progress.show')" wire:navigate class="text-sm">{{ __('View all') }}</flux:link>
                </x-slot:actions>
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($achievements as $event)
                        <li class="flex items-center gap-3 px-5 py-3">
                            <flux:icon :icon="$event['icon']" variant="mini" class="shrink-0 text-accent" />
                            <span class="min-w-0 flex-1 truncate text-sm text-zinc-900 dark:text-white">{{ $event['title'] }}</span>
                            <span class="shrink-0 text-xs text-zinc-500">{{ $event['date']->isoFormat('ll') }}</span>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Project evaluations')" :padded="false" class="lg:col-span-2">
            @if ($evaluations->isEmpty())
                <x-ui.empty-state icon="clipboard-document-check" :heading="__('No evaluations yet')" :description="__('Published evaluations from your lead mentors will appear here at the end of each project.')" />
            @else
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($evaluations as $evaluation)
                        <li>
                            <a href="{{ route('evaluations.show', $evaluation) }}" wire:navigate class="flex items-center gap-3 px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                                <div class="min-w-0 flex-1">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $evaluation->project->name }}</div>
                                    <div class="text-xs text-zinc-500">{{ __('Published :date', ['date' => $evaluation->published_at->isoFormat('ll')]) }}</div>
                                </div>
                                <span class="text-sm font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $evaluation->final_score }} <span class="font-normal text-zinc-500">/ 100</span></span>
                            </a>
                        </li>
                    @endforeach
                </ul>
            @endif
        </x-ui.panel>
    </div>

    @include('dashboard.partials.mentorship-mentee')
</x-layouts::app>
