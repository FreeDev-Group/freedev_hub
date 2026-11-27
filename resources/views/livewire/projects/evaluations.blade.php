<div class="space-y-4">
    @if ($project->isClosed())
        <flux:callout icon="lock-closed" color="green" :heading="__('Project closed')" :text="__('Closed on :date by :name. Evaluations are final.', ['date' => $project->closed_at->isoFormat('ll'), 'name' => $project->closer?->name ?? '—'])" />
    @elseif ($seesAll && $project->status !== \App\Enums\ProjectStatus::Completed)
        <flux:callout icon="information-circle" :heading="__('Evaluations open when the project is completed')" :text="$canEvaluate ? __('Set the project status to Completed in Settings, then evaluate each participating mentee.') : __('The lead mentor evaluates each mentee once the project is completed.')" />
    @endif

    @error('evaluation')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror
    @error('template_id')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror
    @error('closure')
        <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
    @enderror

    <x-ui.panel :heading="__('Mentee evaluations')" :description="$seesAll ? __(':published of :total published', ['published' => $publishedCount, 'total' => $menteeCount]) : null" :padded="false">
        @if ($canEvaluate && $project->isOpenForEvaluation())
            <x-slot:actions>
                @if ($templates->isNotEmpty())
                    <flux:select wire:model="template_id" size="sm" class="max-w-52" :aria-label="__('Evaluation template')">
                        @foreach ($templates as $option)
                            <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                        @endforeach
                    </flux:select>
                @endif
                <flux:modal.trigger name="confirm-project-close">
                    <flux:button size="sm" icon="lock-closed" :disabled="$publishedCount < $menteeCount">{{ __('Close project') }}</flux:button>
                </flux:modal.trigger>
            </x-slot:actions>
        @endif

        @if ($rows->isEmpty())
            <x-ui.empty-state icon="clipboard-document-check"
                :heading="$seesAll ? __('No participating mentees') : __('No published evaluation yet')"
                :description="$seesAll ? __('Mentees added to the project are evaluated individually at the end.') : __('Your lead mentor’s evaluation will appear here once published.')" />
        @else
            <x-ui.table :caption="__('Mentee evaluations')">
                <x-slot:head>
                    <x-ui.table.th>{{ __('Mentee') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Status') }}</x-ui.table.th>
                    <x-ui.table.th align="end">{{ __('Score') }}</x-ui.table.th>
                    <x-ui.table.th>{{ __('Published') }}</x-ui.table.th>
                    <x-ui.table.th align="end"><span class="sr-only">{{ __('Actions') }}</span></x-ui.table.th>
                </x-slot:head>
                @foreach ($rows as ['mentee' => $mentee, 'evaluation' => $evaluation])
                    <tr wire:key="evaluation-row-{{ $mentee->id }}">
                        <x-ui.table.td>
                            <div class="flex items-center gap-2">
                                <flux:avatar size="xs" :name="$mentee->name" :initials="$mentee->initials()" />
                                <span class="font-medium text-zinc-900 dark:text-white">{{ $mentee->name }}</span>
                            </div>
                        </x-ui.table.td>
                        <x-ui.table.td>
                            @if ($evaluation)
                                <x-ui.badge :value="$evaluation->status" />
                            @else
                                <flux:badge size="sm">{{ __('Not started') }}</flux:badge>
                            @endif
                        </x-ui.table.td>
                        <x-ui.table.td align="end" class="tabular-nums">
                            {{ $evaluation?->final_score !== null ? $evaluation->final_score.' / 100' : '—' }}
                        </x-ui.table.td>
                        <x-ui.table.td class="text-zinc-500">
                            {{ $evaluation?->published_at?->isoFormat('ll') ?? '—' }}
                        </x-ui.table.td>
                        <x-ui.table.td align="end">
                            @if ($evaluation)
                                <flux:button size="sm" :variant="$evaluation->isPublished() ? 'ghost' : 'filled'" :href="route('evaluations.show', $evaluation)" wire:navigate>
                                    {{ $evaluation->isPublished() || ! $canEvaluate ? __('View') : __('Continue') }}
                                </flux:button>
                            @elseif ($canEvaluate && $project->isOpenForEvaluation())
                                <flux:button size="sm" variant="primary" wire:click="start({{ $mentee->id }})" :disabled="$templates->isEmpty()">{{ __('Evaluate') }}</flux:button>
                            @endif
                        </x-ui.table.td>
                    </tr>
                @endforeach
            </x-ui.table>
        @endif
    </x-ui.panel>

    @if ($canEvaluate && $project->isOpenForEvaluation() && $templates->isEmpty())
        <flux:text size="sm">{{ __('No evaluation template is available. Ask an administrator to create one.') }}</flux:text>
    @endif

    @if ($canEvaluate && $project->isOpenForEvaluation())
        <x-ui.confirm-dialog name="confirm-project-close" :heading="__('Close :name?', ['name' => $project->name])" :description="__('Pedagogical closure freezes members and evaluations. It requires a published evaluation for every participating mentee.')">
            <flux:button variant="primary" wire:click="close">{{ __('Close project') }}</flux:button>
        </x-ui.confirm-dialog>
    @endif
</div>
