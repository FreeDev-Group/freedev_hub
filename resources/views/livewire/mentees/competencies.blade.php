<div>
    <x-ui.panel :heading="__('Competencies')" :description="__('Current level per skill, from the latest mentor assessment.')" :padded="false">
        @if ($canAssess)
            <x-slot:actions>
                <flux:button size="sm" icon="plus" wire:click="assess">{{ __('Assess skill') }}</flux:button>
            </x-slot:actions>
        @endif

        @if ($current->isEmpty())
            <x-ui.empty-state icon="puzzle-piece" :heading="__('No competencies assessed yet')" :description="__('Levels are recorded only through explicit assessment by the mentor.')" />
        @else
            @foreach ($current as $categoryName => $assessments)
                <div class="border-b border-zinc-100 bg-zinc-50/60 px-5 py-2 text-xs font-medium text-zinc-500 last:border-0 dark:border-zinc-800 dark:bg-zinc-800/30 dark:text-zinc-400">{{ $categoryName }}</div>
                <ul class="divide-y divide-zinc-100 border-b border-zinc-100 last:border-0 dark:divide-zinc-800 dark:border-zinc-800">
                    @foreach ($assessments as $assessment)
                        <li class="flex flex-col gap-2 px-5 py-3 sm:flex-row sm:items-center sm:gap-4" wire:key="current-{{ $assessment->skill_id }}">
                            <div class="min-w-0 sm:w-1/3">
                                <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $assessment->skill->name }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">{{ $assessment->assessed_at->isoFormat('ll') }} · {{ $assessment->assessor->name }}</div>
                            </div>
                            <x-ui.level-meter :level="$assessment->level" class="flex-1" />
                            <div class="flex shrink-0 gap-1">
                                <flux:button size="sm" variant="ghost" icon="clock" wire:click="showHistory({{ $assessment->skill_id }})">{{ __('History') }}</flux:button>
                                @if ($canAssess && ! $assessment->skill->isArchived())
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="assess({{ $assessment->skill_id }})">{{ __('Reassess') }}</flux:button>
                                @endif
                            </div>
                        </li>
                    @endforeach
                </ul>
            @endforeach
        @endif
    </x-ui.panel>

    @if ($canAssess)
        <flux:modal name="assess-skill" class="w-full max-w-lg">
            <form wire:submit="save" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Assess competency') }}</flux:heading>
                    <flux:text class="mt-1">{{ __('Each assessment is kept in the history; the latest one sets the current level.') }}</flux:text>
                </div>

                <flux:select wire:model="skill_id" :label="__('Skill')">
                    <flux:select.option value="">{{ __('Select a skill') }}</flux:select.option>
                    @foreach ($categories as $category)
                        @foreach ($category->skills as $option)
                            <flux:select.option :value="$option->id">{{ $category->name }} — {{ $option->name }}</flux:select.option>
                        @endforeach
                    @endforeach
                </flux:select>

                <flux:radio.group wire:model="level" :label="__('Level')" variant="cards" class="flex-col">
                    @foreach ($levels as $option)
                        <flux:radio :value="(string) $option->value" :label="$option->value.' — '.$option->label()" />
                    @endforeach
                </flux:radio.group>

                <flux:textarea wire:model="comment" :label="__('Justification')" :description="__('What did you observe? This is shared with the mentee.')" rows="3" required />
                <flux:input wire:model="evidence_url" :label="__('Evidence link')" type="url" placeholder="https://" :badge="__('Optional')" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Record assessment') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    <flux:modal name="skill-history" class="w-full max-w-lg">
        <flux:heading size="lg">{{ $history->first()?->skill->name ?? __('History') }}</flux:heading>
        <ol class="relative mt-5 space-y-5 border-s border-zinc-200 ps-5 dark:border-zinc-700">
            @foreach ($history as $entry)
                <li class="relative" wire:key="history-{{ $entry->id }}">
                    <span @class(['absolute -start-[1.6rem] top-1 size-2.5 rounded-full ring-4 ring-white dark:ring-zinc-800', 'bg-accent' => $loop->first, 'bg-zinc-300 dark:bg-zinc-600' => ! $loop->first])></span>
                    <x-ui.level-meter :level="$entry->level" />
                    <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $entry->assessed_at->isoFormat('lll') }} · {{ $entry->assessor->name }}</div>
                    <p class="mt-1 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $entry->comment }}</p>
                    @if ($entry->evidence_url)
                        <flux:link :href="$entry->evidence_url" target="_blank" rel="noopener noreferrer" class="mt-1 inline-flex items-center gap-1 text-sm">{{ __('Evidence') }} <flux:icon.arrow-top-right-on-square variant="micro" /></flux:link>
                    @endif
                </li>
            @endforeach
        </ol>
    </flux:modal>
</div>
