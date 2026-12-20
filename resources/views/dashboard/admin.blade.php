<x-layouts::app :title="__('Dashboard')">
    <x-ui.page-header :heading="__('Overview')" :description="__('Platform-wide activity across mentors and mentees.')" />

    <div class="grid grid-cols-2 gap-3 sm:gap-4 lg:grid-cols-4">
        <x-ui.stat :label="__('Mentees')" :value="number_format($mentorship['mentees'])" :hint="trans_choice(':count without mentor|:count without mentor', $mentorship['unassigned'])" icon="user-group" />
        <x-ui.stat :label="__('Mentors')" :value="number_format($mentorship['mentors'])" :hint="trans_choice(':count active mentorship|:count active mentorships', $mentorship['active_mentorships'])" icon="academic-cap" />
        <x-ui.stat :label="__('Pending validations')" :value="number_format($mentorship['pending_validations'])" :hint="__('Submissions awaiting a mentor')" icon="check-badge" />
        <x-ui.stat :label="__('Pending evaluations')" :value="number_format($mentorship['pending_evaluations'])" :hint="__('Mentees of completed projects')" icon="clipboard-document-check" />
    </div>

    <div class="mt-6 grid gap-6 lg:grid-cols-3">
        <x-ui.panel :heading="__('Performance evolution')" :description="__('Average published project score per month.')" class="lg:col-span-2">
            @if ($performanceChart['total'] === 0)
                <x-ui.empty-state icon="chart-bar" :heading="__('No published evaluations yet')" :description="__('Scores appear once mentors publish project evaluations.')" />
            @else
                <x-ui.chart :config="$performanceChart" :label="__('Performance evolution')" />
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Project completion')">
            @php($projectTotal = max(1, $projectStatuses->sum()))
            <ul class="space-y-4">
                @foreach ($projectStatuses as $status => $count)
                    @php($statusEnum = \App\Enums\ProjectStatus::from($status))
                    <li>
                        <div class="mb-1.5 flex items-center justify-between text-sm">
                            <span class="text-zinc-700 dark:text-zinc-300">{{ $statusEnum->label() }}</span>
                            <span class="tabular-nums text-zinc-500">{{ $count }}</span>
                        </div>
                        <flux:progress :value="round($count / $projectTotal * 100)" :color="$statusEnum->color()" />
                    </li>
                @endforeach
            </ul>
        </x-ui.panel>

        <x-ui.panel :heading="__('Cohort progression')" :description="__('Validated work and published scores of current cohorts.')" :padded="false" class="lg:col-span-2">
            @if ($cohorts->isEmpty())
                <x-ui.empty-state icon="rectangle-group" :heading="__('No current cohorts')" :description="__('Planned and active cohorts are summarised here.')" />
            @else
                <x-ui.table :caption="__('Cohort progression')">
                    <x-slot:head>
                        <x-ui.table.th>{{ __('Cohort') }}</x-ui.table.th>
                        <x-ui.table.th align="end">{{ __('Mentees') }}</x-ui.table.th>
                        <x-ui.table.th align="end">{{ __('Validated tasks') }}</x-ui.table.th>
                        <x-ui.table.th>{{ __('Training') }}</x-ui.table.th>
                        <x-ui.table.th align="end">{{ __('Average score') }}</x-ui.table.th>
                    </x-slot:head>
                    @foreach ($cohorts as $row)
                        <tr>
                            <x-ui.table.td>
                                <span class="font-medium text-zinc-900 dark:text-white">{{ $row['cohort']->name }}</span>
                                <x-ui.badge :value="$row['cohort']->status" class="ms-2" />
                            </x-ui.table.td>
                            <x-ui.table.td align="end" class="tabular-nums">{{ $row['mentees'] }}</x-ui.table.td>
                            <x-ui.table.td align="end" class="tabular-nums">{{ $row['tasks'] }}</x-ui.table.td>
                            <x-ui.table.td>
                                <div class="flex items-center gap-2">
                                    <flux:progress class="w-20" :value="$row['trainings_total'] ? round($row['trainings'] / $row['trainings_total'] * 100) : 0" />
                                    <span class="text-xs tabular-nums text-zinc-500">{{ $row['trainings'] }}/{{ $row['trainings_total'] }}</span>
                                </div>
                            </x-ui.table.td>
                            <x-ui.table.td align="end" class="tabular-nums">{{ $row['average_score'] ?? '—' }}</x-ui.table.td>
                        </tr>
                    @endforeach
                </x-ui.table>
            @endif
        </x-ui.panel>

        <x-ui.panel :heading="__('Skills distribution')" :description="__('Current competency levels across mentees.')">
            @if ($skillsChart['total'] === 0)
                <x-ui.empty-state icon="puzzle-piece" :heading="__('No assessments yet')" />
            @else
                <x-ui.chart :config="$skillsChart" :label="__('Skills distribution')" />
            @endif
        </x-ui.panel>
    </div>

    <x-ui.panel class="mt-6" :heading="__('Recently added users')" :description="__(':users accounts · :inactive deactivated', ['users' => number_format($stats['users']), 'inactive' => number_format($stats['inactive'])])" :padded="false">
        @if ($recentUsers->isEmpty())
            <x-ui.empty-state icon="users" :heading="__('No users yet')" :description="__('Accounts you create will be listed here.')" />
        @else
            <x-ui.table :caption="__('Recently added users')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Name') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Role') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('Added') }}</x-ui.table.th>
                </x-slot:head>

                @foreach ($recentUsers as $member)
                    <tr>
                        <x-ui.table.td>
                            <div class="flex items-center gap-3">
                                <flux:avatar size="xs" :name="$member->name" :initials="$member->initials()" />
                                <div class="min-w-0">
                                    <div class="truncate font-medium text-zinc-900 dark:text-white">{{ $member->name }}</div>
                                    <div class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $member->email }}</div>
                                </div>
                            </div>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            @if ($role = $member->primaryRole())
                                <x-ui.badge :value="$role" />
                            @else
                                <span class="text-zinc-400">—</span>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td>
                            @if ($member->is_active)
                                <flux:badge size="sm" color="green" inset="top bottom">{{ __('Active') }}</flux:badge>
                            @else
                                <flux:badge size="sm" color="zinc" inset="top bottom">{{ __('Deactivated') }}</flux:badge>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td align="end" class="text-zinc-500">
                            <time datetime="{{ $member->created_at->toIso8601String() }}">{{ $member->created_at->diffForHumans() }}</time>
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.panel>

    @include('dashboard.partials.mentorship-admin')
</x-layouts::app>
