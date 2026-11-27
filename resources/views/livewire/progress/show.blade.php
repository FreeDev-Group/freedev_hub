@php($mentor = $mentee->activeMentorship?->mentor)
<div>
    <x-ui.page-header
        :heading="$isSelf ? __('My progress') : __('Progress card')"
        :description="__('Only mentor-validated work, explicit assessments and published evaluations count.')"
        :breadcrumbs="$isSelf ? [] : [
            ...(auth()->user()->can(\App\Enums\Permission::ManageMentees->value) ? [__('Mentees') => route('mentees.index')] : [__('Mentorships') => route('admin.mentorships.index')]),
            $mentee->name => route('mentees.show', $mentee),
            __('Progress card') => null,
        ]"
    >
        <x-slot:actions>
            <flux:button size="sm" variant="ghost" icon="identification" :href="route('mentees.show', $mentee)" wire:navigate>{{ __('Profile') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    {{-- Identity --}}
    <div class="mb-6 flex flex-wrap items-center gap-x-6 gap-y-3 rounded-xl border border-zinc-200 bg-white px-5 py-4 dark:border-zinc-800 dark:bg-zinc-900">
        <div class="flex items-center gap-3">
            <flux:avatar :name="$mentee->name" :initials="$mentee->initials()" />
            <div>
                <div class="font-semibold text-zinc-900 dark:text-white">{{ $mentee->name }}</div>
                <div class="text-sm text-zinc-500">{{ $mentee->email }}</div>
            </div>
        </div>
        <dl class="flex flex-wrap gap-x-6 gap-y-2 text-sm sm:ms-auto">
            <div><dt class="text-xs text-zinc-500">{{ __('Mentor') }}</dt><dd class="font-medium">{{ $mentor?->name ?? '—' }}</dd></div>
            <div><dt class="text-xs text-zinc-500">{{ __('Cohort') }}</dt><dd class="font-medium">{{ $mentee->cohort?->name ?? '—' }}</dd></div>
            <div><dt class="text-xs text-zinc-500">{{ __('Member since') }}</dt><dd class="font-medium">{{ $mentee->created_at->isoFormat('ll') }}</dd></div>
        </dl>
    </div>

    <div class="mb-6 grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <x-ui.stat :label="__('Validated tasks')" :value="$tasks->count()" icon="check-circle" />
        <x-ui.stat :label="__('Validated training')" :value="$trainings->count()" icon="academic-cap" />
        <x-ui.stat :label="__('Evaluated projects')" :value="$evaluations->count()" icon="clipboard-document-check" />
        <x-ui.stat :label="__('Average score')" :value="$averageScore !== null ? $averageScore.' / 100' : '—'" icon="chart-bar" />
    </div>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Performance evolution')" :description="__('Published end-of-project scores.')">
                @if ($evaluations->count() >= 2)
                    <x-ui.chart :config="$chart" :label="__('Performance evolution')" />
                @elseif ($evaluations->isEmpty())
                    <x-ui.empty-state icon="chart-bar" :heading="__('No published evaluations yet')" :description="__('Scores appear here once lead mentors publish project evaluations.')" />
                @else
                    <flux:text>{{ __('The evolution chart appears after a second published evaluation.') }}</flux:text>
                @endif
            </x-ui.panel>

            <x-ui.panel :heading="__('Projects')" :padded="false">
                @if ($projects->isEmpty())
                    <x-ui.empty-state icon="folder" :heading="__('No projects yet')" :description="__('Projects the mentee takes part in are listed here.')" />
                @else
                    <x-ui.table :caption="__('Projects')">
                        <x-slot:head>
                            <x-ui.table.th>{{ __('Project') }}</x-ui.table.th>
                            <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                            <x-ui.table.th align="end">{{ __('Published score') }}</x-ui.table.th>
                        </x-slot:head>
                        @foreach ($projects as ['project' => $project, 'evaluation' => $evaluation])
                            <tr wire:key="project-{{ $project->id }}">
                                <x-ui.table.td class="font-medium text-zinc-900 dark:text-white">{{ $project->name }}</x-ui.table.td>
                                <x-ui.table.td><x-ui.badge :value="$project->status" /></x-ui.table.td>
                                <x-ui.table.td align="end" class="tabular-nums">
                                    @if ($evaluation)
                                        <flux:link :href="route('evaluations.show', $evaluation)" wire:navigate>{{ $evaluation->final_score }} / 100</flux:link>
                                    @else
                                        <span class="text-zinc-400">—</span>
                                    @endif
                                </x-ui.table.td>
                            </tr>
                        @endforeach
                    </x-ui.table>
                @endif
            </x-ui.panel>

            <x-ui.panel :heading="__('Competencies')" :description="__('Current level per skill, as assessed by the mentor.')" :padded="false">
                @if ($competencies->isEmpty())
                    <x-ui.empty-state icon="puzzle-piece" :heading="__('No competencies assessed yet')" :description="__('Levels are recorded explicitly by the mentor.')" />
                @else
                    @foreach ($competencies as $category => $assessments)
                        <div class="border-b border-zinc-100 last:border-0 dark:border-zinc-800">
                            <div class="px-5 pt-3 text-xs font-medium uppercase tracking-wide text-zinc-500">{{ $category }}</div>
                            <ul>
                                @foreach ($assessments as $assessment)
                                    <li class="flex items-center gap-3 px-5 py-2">
                                        <span class="min-w-0 flex-1 truncate text-sm text-zinc-800 dark:text-zinc-200">{{ $assessment->skill->name }}</span>
                                        <x-ui.level-meter :level="$assessment->level" />
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @endforeach
                @endif
            </x-ui.panel>

            <div class="grid gap-6 md:grid-cols-2">
                <x-ui.panel :heading="__('Validated tasks')" :padded="false">
                    @if ($tasks->isEmpty())
                        <x-ui.empty-state icon="check-circle" :heading="__('No validated tasks yet')" />
                    @else
                        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($tasks->take(8) as $task)
                                <li class="px-5 py-3">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $task->title }}</div>
                                    <div class="truncate text-xs text-zinc-500">{{ $task->project->name }} · {{ $task->validated_at->isoFormat('ll') }}</div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($tasks->count() > 8)
                            <div class="border-t border-zinc-100 px-5 py-2.5 text-xs text-zinc-500 dark:border-zinc-800">{{ __('Latest 8 of :total', ['total' => $tasks->count()]) }}</div>
                        @endif
                    @endif
                </x-ui.panel>
                <x-ui.panel :heading="__('Validated training')" :padded="false">
                    @if ($trainings->isEmpty())
                        <x-ui.empty-state icon="academic-cap" :heading="__('No validated training yet')" />
                    @else
                        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                            @foreach ($trainings->take(8) as $assignment)
                                <li class="px-5 py-3">
                                    <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $assignment->training->title }}</div>
                                    <div class="text-xs text-zinc-500">{{ $assignment->validated_at->isoFormat('ll') }}</div>
                                </li>
                            @endforeach
                        </ul>
                        @if ($trainings->count() > 8)
                            <div class="border-t border-zinc-100 px-5 py-2.5 text-xs text-zinc-500 dark:border-zinc-800">{{ __('Latest 8 of :total', ['total' => $trainings->count()]) }}</div>
                        @endif
                    @endif
                </x-ui.panel>
            </div>
        </div>

        <div class="space-y-6">
            <x-ui.panel :heading="__('Development goals')" :padded="false">
                @if ($goals->isEmpty())
                    <x-ui.empty-state icon="flag" :heading="__('No development goals yet')" />
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($goals as $goal)
                            <li class="flex items-center gap-3 px-5 py-3">
                                <span @class(['min-w-0 flex-1 truncate text-sm', 'font-medium text-zinc-900 dark:text-white' => ! $goal->status->isClosed(), 'text-zinc-500' => $goal->status->isClosed()])>{{ $goal->title }}</span>
                                <x-ui.badge :value="$goal->status" />
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>

            <x-ui.panel :heading="__('Mentor feedback')" :padded="false">
                @if ($feedback->isEmpty())
                    <x-ui.empty-state icon="chat-bubble-left-right" :heading="__('No feedback yet')" />
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($feedback as $item)
                            <li class="px-5 py-3">
                                <div class="text-xs text-zinc-500">{{ $item['context'] }}</div>
                                <p class="mt-1 line-clamp-4 whitespace-pre-line text-sm text-zinc-800 dark:text-zinc-200">{{ $item['body'] }}</p>
                                <div class="mt-1 text-xs text-zinc-400">{{ $item['author'] ?? '—' }} · {{ $item['date']?->isoFormat('ll') }}</div>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>

            @if ($github)
                <x-ui.panel :heading="__('GitHub activity')" :description="__('Indicator only, from linked project repositories. Not part of official progression.')">
                    <a href="{{ $github['account']->url() }}" target="_blank" rel="noopener noreferrer" class="text-sm font-medium text-zinc-900 hover:underline dark:text-white">{{ '@'.$github['account']->login }}</a>
                    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                        @foreach (\App\Enums\GitHubActivityType::cases() as $type)
                            <div>
                                <dt class="text-xs text-zinc-500">{{ $type->label() }}</dt>
                                <dd class="mt-0.5 font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $github['counts'][$type->value] }}</dd>
                            </div>
                        @endforeach
                    </dl>
                    @if ($github['last_at'])
                        <flux:text size="sm" class="mt-3">{{ __('Last activity :time', ['time' => \Illuminate\Support\Carbon::parse($github['last_at'])->diffForHumans()]) }}</flux:text>
                    @endif
                </x-ui.panel>
            @endif

            <x-ui.panel :heading="__('Achievement timeline')">
                @if ($timeline->isEmpty())
                    <x-ui.empty-state icon="clock" :heading="__('No achievements yet')" :description="__('Validated work, assessments and evaluations appear here.')" />
                @else
                    <ol class="relative space-y-4 border-s border-zinc-200 ps-5 dark:border-zinc-800">
                        @foreach ($timeline as $event)
                            <li class="relative">
                                <span class="absolute -start-[1.85rem] flex size-5 items-center justify-center rounded-full bg-white ring-1 ring-zinc-200 dark:bg-zinc-900 dark:ring-zinc-700">
                                    <flux:icon :icon="$event['icon']" variant="micro" class="size-3 text-accent" />
                                </span>
                                <div class="text-sm font-medium text-zinc-900 dark:text-white">{{ $event['title'] }}</div>
                                <div class="text-xs text-zinc-500">{{ $event['date']->isoFormat('ll') }}@if ($event['detail']) · {{ $event['detail'] }}@endif</div>
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-ui.panel>
        </div>
    </div>
</div>
