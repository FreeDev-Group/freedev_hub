<div>
    <x-ui.page-header :heading="__('Evaluations')" :description="__('Individual end-of-project evaluations of the mentees in projects you lead.')" />

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:radio.group wire:model.live="filter" variant="segmented" size="sm" class="w-fit" :aria-label="__('Filter')">
                <flux:radio value="pending" :label="__('To do (:count)', ['count' => $pendingCount])" />
                <flux:radio value="published" :label="__('Published')" />
                <flux:radio value="all" :label="__('All')" />
            </flux:radio.group>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search mentee or project')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
        </x-ui.toolbar>

        @if ($rows->isEmpty() && $search !== '')
            <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching evaluations')" :description="__('Try a different search.')" />
        @elseif ($rows->isEmpty())
            <x-ui.empty-state icon="clipboard-document-check"
                :heading="$filter === 'pending' ? __('No evaluations to write') : __('No evaluations yet')"
                :description="__('When a project you lead is completed, each participating mentee appears here for evaluation.')" />
        @else
            <x-ui.table :caption="__('Evaluations')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Mentee') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Project') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('Score') }}</x-ui.table.th>
                    <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                </x-slot:head>
                @foreach ($rows as ['project' => $project, 'mentee' => $mentee, 'evaluation' => $evaluation])
                    <tr wire:key="row-{{ $project->id }}-{{ $mentee->id }}">
                        <x-ui.table.td class="font-medium text-zinc-900 dark:text-white">{{ $mentee->name }}</x-ui.table.td>
                        <x-ui.table.td>
                            <flux:link :href="route('projects.show', ['project' => $project, 'tab' => 'evaluations'])" wire:navigate variant="subtle">{{ $project->name }}</flux:link>
                            @if ($project->isClosed())
                                <flux:icon.lock-closed variant="micro" class="ms-1 inline text-zinc-400" />
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td>
                            @if ($evaluation)
                                <x-ui.badge :value="$evaluation->status" />
                            @else
                                <flux:badge size="sm">{{ __('Not started') }}</flux:badge>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td align="end" class="tabular-nums">{{ $evaluation?->final_score !== null ? $evaluation->final_score.' / 100' : '—' }}</x-ui.table.td>
                        <x-ui.table.td align="end">
                            <flux:button size="sm" variant="ghost" :href="$evaluation ? route('evaluations.show', $evaluation) : route('projects.show', ['project' => $project, 'tab' => 'evaluations'])" wire:navigate>
                                {{ $evaluation?->isPublished() ? __('View') : ($evaluation ? __('Continue') : __('Evaluate')) }}
                            </flux:button>
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.panel>
</div>
