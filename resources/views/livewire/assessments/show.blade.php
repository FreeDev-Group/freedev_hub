@php($a = $assessment)
<div>
    <x-ui.page-header :heading="__('Initial assessment · :name', ['name' => $a->mentee->name])"
        :description="__(':assessor · :date', ['assessor' => $a->assessor->name, 'date' => $a->assessed_on->isoFormat('ll')])"
        :breadcrumbs="auth()->user()->is($a->mentee) ? [__('My progress') => route('progress.show'), __('Initial assessment') => null] : [$a->mentee->name => route('mentees.show', ['mentee' => $a->mentee, 'tab' => 'assessments']), __('Initial assessment') => null]">
        <x-slot:actions>
            <x-ui.badge :value="$a->status" />
            @if ($editable)
                <flux:button size="sm" wire:click="save" wire:loading.attr="disabled">{{ __('Save draft') }}</flux:button>
                <flux:modal.trigger name="publish-assessment">
                    <flux:button size="sm" variant="primary">{{ __('Publish') }}</flux:button>
                </flux:modal.trigger>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($errors->any())
        <flux:callout variant="danger" icon="exclamation-triangle" class="mb-6" :heading="$errors->first()" />
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Criteria')" :description="$a->isPublished() ? __('Baseline level compared with the latest assessment recorded afterwards.') : __('Levels 0–4; a comment helps the mentee understand the level.')" :padded="false">
                @if ($rows->isEmpty())
                    <x-ui.empty-state icon="adjustments-horizontal" :heading="__('No criteria')" :description="__('Administrators configure criteria in Administration → Onboarding and assessment. Add catalog skills below.')" />
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($rows as $row)
                            @php($score = $row['score'])
                            <li class="px-5 py-4" wire:key="score-{{ $score->id }}">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ __($score->criterion_name) }}</span>
                                    @if ($score->skill_id)
                                        <flux:badge size="sm" color="zinc" icon="chart-bar">{{ __('Catalog skill') }}</flux:badge>
                                    @endif
                                </div>
                                @if ($editable)
                                    <div class="mt-3 grid gap-3 sm:grid-cols-3">
                                        <flux:select wire:model="scores.{{ $score->id }}.level" :aria-label="__('Level')">
                                            <flux:select.option value="">{{ __('Not assessed yet') }}</flux:select.option>
                                            @foreach ($levels as $level)
                                                <flux:select.option :value="$level->value">{{ $level->value }} · {{ $level->label() }}</flux:select.option>
                                            @endforeach
                                        </flux:select>
                                        <flux:input wire:model="scores.{{ $score->id }}.comment" class="sm:col-span-2" :placeholder="__('Observation (optional)')" :aria-label="__('Comment')" />
                                    </div>
                                @else
                                    <div class="mt-2 flex flex-wrap items-center gap-x-6 gap-y-2">
                                        @if ($score->level)
                                            <div><flux:text size="sm" class="mb-1">{{ __('Initial level') }}</flux:text><x-ui.level-meter :level="$score->level" /></div>
                                        @endif
                                        <div>
                                            <flux:text size="sm" class="mb-1">{{ __('Current level') }}</flux:text>
                                            @if ($row['current'])
                                                <div class="flex items-center gap-2">
                                                    <x-ui.level-meter :level="$row['current']" />
                                                    @if ($row['delta'] > 0)
                                                        <flux:badge size="sm" color="green">+{{ $row['delta'] }}</flux:badge>
                                                    @elseif ($row['delta'] < 0)
                                                        <flux:badge size="sm" color="red">{{ $row['delta'] }}</flux:badge>
                                                    @endif
                                                </div>
                                                <flux:text size="sm" class="mt-0.5 text-zinc-400">{{ $row['current_at']?->isoFormat('ll') }}</flux:text>
                                            @else
                                                <flux:text size="sm" class="text-zinc-400">{{ __('No later assessment yet') }}</flux:text>
                                            @endif
                                        </div>
                                    </div>
                                    @if ($score->comment)
                                        <flux:text size="sm" class="mt-2 whitespace-pre-line">{{ $score->comment }}</flux:text>
                                    @endif
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
                @if ($editable)
                    <div class="border-t border-zinc-200 px-5 py-4 dark:border-zinc-800">
                        <flux:select wire:model="skill_ids" multiple size="5" :label="__('Additional catalog skills')" :description="__('Saved with the draft; their levels are added to the competency history on publication.')">
                            @foreach ($categories as $category)
                                @foreach ($category->skills as $skill)
                                    <flux:select.option :value="$skill->id">{{ $category->name }} · {{ $skill->name }}</flux:select.option>
                                @endforeach
                            @endforeach
                        </flux:select>
                        <flux:error name="skill_ids" />
                    </div>
                @endif
            </x-ui.panel>
        </div>

        <div class="space-y-6">
            <x-ui.panel :heading="__('Summary and recommendations')">
                @if ($editable)
                    <div class="space-y-4">
                        <flux:input type="date" wire:model="assessed_on" :label="__('Assessment date')" required />
                        <flux:textarea wire:model="learning_objectives" :label="__('Learning objectives')" rows="3" />
                        <flux:textarea wire:model="summary" :label="__('Summary')" rows="4" :description="__('Required to publish.')" />
                        <flux:textarea wire:model="recommendations" :label="__('Recommendations')" rows="4" :description="__('Required to publish.')" />
                        <flux:input wire:model="evidence_url" type="url" :label="__('Evidence link')" placeholder="https://" />
                    </div>
                @else
                    <dl class="space-y-4 text-sm">
                        @foreach (['learning_objectives' => __('Learning objectives'), 'summary' => __('Summary'), 'recommendations' => __('Recommendations')] as $field => $label)
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt>
                                <dd class="mt-1 whitespace-pre-line text-zinc-900 dark:text-white">{{ $a->{$field} ?: '—' }}</dd>
                            </div>
                        @endforeach
                        @if ($a->evidence_url)
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Evidence') }}</dt>
                                <dd class="mt-1"><flux:link :href="$a->evidence_url" external>{{ __('Open evidence') }}</flux:link></dd>
                            </div>
                        @endif
                        @if ($a->published_at)
                            <div>
                                <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Published') }}</dt>
                                <dd class="mt-1 text-zinc-900 dark:text-white">{{ $a->published_at->isoFormat('lll') }}</dd>
                            </div>
                        @endif
                    </dl>
                @endif
            </x-ui.panel>
        </div>
    </div>

    @if ($editable)
        <x-ui.confirm-dialog name="publish-assessment" :heading="__('Publish the assessment?')"
            :description="__('Publishing is final. The mentee is notified and catalog skill levels are added to their competency history.')">
            <flux:button variant="primary" wire:click="publish">{{ __('Publish') }}</flux:button>
        </x-ui.confirm-dialog>
    @endif
</div>
