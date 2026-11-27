<div>
    <x-ui.page-header
        :heading="__('Evaluation of :name', ['name' => $evaluation->mentee->name])"
        :description="$evaluation->project->name.' · '.$evaluation->template_name"
        :breadcrumbs="auth()->user()->can('view', $evaluation->project)
            ? [__('Projects') => route('projects.index'), $evaluation->project->name => route('projects.show', ['project' => $evaluation->project, 'tab' => 'evaluations']), __('Evaluation') => null]
            : [$evaluation->mentee->name => route('progress.show', $evaluation->mentee), __('Evaluation') => null]"
    >
        <x-slot:actions>
            <x-ui.badge :value="$evaluation->status" />
        </x-slot:actions>
    </x-ui.page-header>

    @error('evaluation')
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-4" :heading="$message" />
    @enderror

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Criteria')" :description="$canEdit ? __('Score each criterion from 0 to 10.') : null" :padded="false">
                <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                    @foreach ($evaluation->scores as $row)
                        <li wire:key="score-{{ $row->id }}" class="px-5 py-4">
                            <div class="flex items-center gap-3">
                                <div class="min-w-0 flex-1">
                                    <div class="text-sm font-medium text-zinc-900 dark:text-white">{{ $row->criterion_name }}</div>
                                    <div class="text-xs text-zinc-500">{{ __('Weight :weight%', ['weight' => $row->weight]) }}</div>
                                </div>
                                @if ($canEdit)
                                    <div class="w-24">
                                        <flux:input wire:model.live.debounce.400ms="scores.{{ $row->id }}.score" type="number" min="0" max="10" step="1" size="sm" suffix="/ 10" :aria-label="__('Score for :criterion', ['criterion' => $row->criterion_name])" />
                                    </div>
                                @else
                                    <span class="text-sm font-semibold tabular-nums text-zinc-900 dark:text-white">{{ $row->score ?? '—' }} <span class="font-normal text-zinc-500">/ 10</span></span>
                                @endif
                            </div>
                            <flux:error name="scores.{{ $row->id }}.score" />
                            @if ($canEdit)
                                <flux:input wire:model="scores.{{ $row->id }}.comment" size="sm" class="mt-2" :placeholder="__('Comment (optional)')" :aria-label="__('Comment for :criterion', ['criterion' => $row->criterion_name])" />
                            @elseif ($row->comment)
                                <p class="mt-1.5 text-sm text-zinc-600 dark:text-zinc-300">{{ $row->comment }}</p>
                            @endif
                        </li>
                    @endforeach
                </ul>
            </x-ui.panel>

            <x-ui.panel :heading="__('Feedback')">
                @if ($canEdit)
                    <div class="space-y-4">
                        <flux:textarea wire:model="strengths" :label="__('Strengths')" rows="3" />
                        <flux:textarea wire:model="weaknesses" :label="__('Areas for improvement')" rows="3" />
                        <flux:textarea wire:model="recommendations" :label="__('Recommendations')" rows="3" />
                    </div>
                @else
                    <dl class="space-y-4 text-sm">
                        @foreach (['strengths' => __('Strengths'), 'weaknesses' => __('Areas for improvement'), 'recommendations' => __('Recommendations')] as $field => $label)
                            <div>
                                <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                                <dd class="mt-1 whitespace-pre-line text-zinc-800 dark:text-zinc-200">{{ $evaluation->{$field} ?: '—' }}</dd>
                            </div>
                        @endforeach
                    </dl>
                @endif
            </x-ui.panel>

            @if ($canEdit)
                <div class="flex flex-wrap justify-end gap-2">
                    <flux:button wire:click="saveDraft">{{ __('Save draft') }}</flux:button>
                    <flux:modal.trigger name="confirm-publish">
                        <flux:button variant="primary" icon="check">{{ __('Publish evaluation') }}</flux:button>
                    </flux:modal.trigger>
                </div>

                <x-ui.confirm-dialog name="confirm-publish" :heading="__('Publish this evaluation?')" :description="__('The mentee will see the scores and feedback. Published evaluations cannot be changed.')">
                    <flux:button variant="primary" wire:click="publish">{{ __('Publish evaluation') }}</flux:button>
                </x-ui.confirm-dialog>
            @endif
        </div>

        <div class="space-y-6">
            <x-ui.stat :label="$canEdit ? __('Score preview') : __('Final score')" :value="$score !== null ? $score.' / 100' : '—'"
                :hint="$score === null ? __(':scored of :total criteria scored', ['scored' => $scoredCount, 'total' => $evaluation->scores->count()]) : null" icon="chart-bar" />

            <x-ui.panel :heading="__('Details')">
                <dl class="space-y-4 text-sm">
                    <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Mentee') }}</dt><dd class="mt-1 font-medium">{{ $evaluation->mentee->name }}</dd></div>
                    @if ($evaluation->mentee->cohort)
                        <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Cohort') }}</dt><dd class="mt-1">{{ $evaluation->mentee->cohort->name }}</dd></div>
                    @endif
                    <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Template') }}</dt><dd class="mt-1">{{ $evaluation->template_name }}</dd></div>
                    <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Started by') }}</dt><dd class="mt-1">{{ $evaluation->author?->name ?? '—' }} · {{ $evaluation->created_at->isoFormat('ll') }}</dd></div>
                    @if ($evaluation->isPublished())
                        <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Published by') }}</dt><dd class="mt-1">{{ $evaluation->publisher?->name ?? '—' }} · {{ $evaluation->published_at->isoFormat('ll') }}</dd></div>
                    @endif
                </dl>
                <flux:text size="sm" class="mt-5">{{ __('Final score = Σ(score × weight) / 10. Only published evaluations count towards the mentee’s progress.') }}</flux:text>
            </x-ui.panel>
        </div>
    </div>
</div>
