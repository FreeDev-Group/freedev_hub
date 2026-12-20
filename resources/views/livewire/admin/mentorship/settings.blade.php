<div>
    <x-ui.page-header :heading="__('Onboarding and assessment')" :description="__('Checklist for new mentees and criteria of initial assessments. Changes apply to new records; history is kept.')" />

    <div class="grid gap-6 lg:grid-cols-2">
        <x-ui.panel :heading="__('Onboarding checklist')" :description="__('The mentor approval always closes the checklist.')" :padded="false">
            <x-slot:actions><flux:button size="sm" icon="plus" wire:click="editStep">{{ __('Add step') }}</flux:button></x-slot:actions>
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($steps as $s)
                    <li @class(['flex items-start gap-3 px-5 py-3', 'opacity-50' => $s->archived_at]) wire:key="step-{{ $s->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __($s->title) }}</span>
                                <x-ui.badge :value="$s->mode" />
                                @unless ($s->is_required)<flux:badge size="sm" color="zinc">{{ __('Optional') }}</flux:badge>@endunless
                                @if ($s->archived_at)<flux:badge size="sm" color="zinc">{{ __('Archived') }}</flux:badge>@endif
                            </div>
                            @if ($s->check_key)<flux:text size="sm" class="mt-0.5">{{ $s->check_key->label() }}</flux:text>@endif
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <flux:button size="xs" variant="ghost" icon="arrow-up" wire:click="moveStep({{ $s->id }}, -1)" :aria-label="__('Move up')" />
                            <flux:button size="xs" variant="ghost" icon="arrow-down" wire:click="moveStep({{ $s->id }}, 1)" :aria-label="__('Move down')" />
                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editStep({{ $s->id }})" :aria-label="__('Edit')" />
                            <flux:button size="xs" variant="ghost" :icon="$s->archived_at ? 'arrow-uturn-left' : 'archive-box'" wire:click="toggleStepArchive({{ $s->id }})" :aria-label="$s->archived_at ? __('Restore') : __('Archive')" />
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.panel>

        <x-ui.panel :heading="__('Initial assessment criteria')" :description="__('Criteria linked to a catalog skill feed the competency history when an assessment is published.')" :padded="false">
            <x-slot:actions><flux:button size="sm" icon="plus" wire:click="editCriterion">{{ __('Add criterion') }}</flux:button></x-slot:actions>
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($criteria as $c)
                    <li @class(['flex items-start gap-3 px-5 py-3', 'opacity-50' => $c->archived_at]) wire:key="criterion-{{ $c->id }}">
                        <div class="min-w-0 flex-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __($c->name) }}</span>
                                @if ($c->skill)<flux:badge size="sm" color="blue" icon="chart-bar">{{ $c->skill->name }}</flux:badge>@endif
                                @if ($c->archived_at)<flux:badge size="sm" color="zinc">{{ __('Archived') }}</flux:badge>@endif
                            </div>
                            @if ($c->description)<flux:text size="sm" class="mt-0.5">{{ __($c->description) }}</flux:text>@endif
                        </div>
                        <div class="flex shrink-0 gap-1">
                            <flux:button size="xs" variant="ghost" icon="pencil-square" wire:click="editCriterion({{ $c->id }})" :aria-label="__('Edit')" />
                            <flux:button size="xs" variant="ghost" :icon="$c->archived_at ? 'arrow-uturn-left' : 'archive-box'" wire:click="toggleCriterionArchive({{ $c->id }})" :aria-label="$c->archived_at ? __('Restore') : __('Archive')" />
                        </div>
                    </li>
                @endforeach
            </ul>
        </x-ui.panel>
    </div>

    <x-ui.panel :heading="__('Thresholds')" :description="__('Configured on the server (config/mentorship.php and environment variables).')" class="mt-6">
        <dl class="grid gap-x-6 gap-y-3 text-sm sm:grid-cols-2 lg:grid-cols-3">
            @foreach ([
                __('Expected onboarding duration (days)') => $thresholds['onboarding']['expected_days'],
                __('First onboarding reminder after (days)') => $thresholds['onboarding']['reminder_after_days'],
                __('Meeting reminders (minutes before)') => implode(', ', $thresholds['meetings']['reminder_minutes']),
                __('Inactive after (days without activity)') => $thresholds['engagement']['inactive_after_days'],
                __('Quiet after (days without activity)') => $thresholds['engagement']['quiet_after_days'],
                __('Signals requiring a follow-up') => $thresholds['engagement']['follow_up_signals'],
            ] as $label => $value)
                <div class="flex justify-between gap-3 border-b border-zinc-100 pb-2 dark:border-zinc-800"><dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt><dd class="tabular-nums text-zinc-900 dark:text-white">{{ $value }}</dd></div>
            @endforeach
        </dl>
    </x-ui.panel>

    <flux:modal name="step-form" class="w-full max-w-lg">
        <form wire:submit="saveStep" class="space-y-5">
            <flux:heading size="lg">{{ $stepId ? __('Edit onboarding step') : __('New onboarding step') }}</flux:heading>
            <flux:input wire:model="step.title" :label="__('Title')" required />
            <flux:textarea wire:model="step.description" :label="__('Instructions')" rows="2" />
            <flux:select wire:model.live="step.mode" :label="__('Completed by')">
                @foreach ($modes as $m)<flux:select.option :value="$m->value">{{ $m->label() }}</flux:select.option>@endforeach
            </flux:select>
            @if ($step['mode'] === 'automatic')
                <flux:select wire:model="step.check_key" :label="__('Platform check')">
                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                    @foreach ($checks as $c)<flux:select.option :value="$c->value">{{ $c->label() }}</flux:select.option>@endforeach
                </flux:select>
            @endif
            <flux:checkbox wire:model="step.is_required" :label="__('Required to approve the onboarding')" />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <flux:modal name="criterion-form" class="w-full max-w-lg">
        <form wire:submit="saveCriterion" class="space-y-5">
            <flux:heading size="lg">{{ $criterionId ? __('Edit criterion') : __('New criterion') }}</flux:heading>
            <flux:input wire:model="criterion.name" :label="__('Name')" required />
            <flux:textarea wire:model="criterion.description" :label="__('Description')" rows="2" />
            <flux:select wire:model="criterion.skill_id" :label="__('Catalog skill (optional)')">
                <flux:select.option value="">{{ __('None') }}</flux:select.option>
                @foreach ($categories as $category) @foreach ($category->skills as $skill)<flux:select.option :value="$skill->id">{{ $category->name }} · {{ $skill->name }}</flux:select.option>@endforeach @endforeach
            </flux:select>
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>
</div>
