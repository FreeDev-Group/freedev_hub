@php($statusEnum = \App\Enums\PlanStatus::class)
<div>
    <x-ui.page-header :heading="$plan->title" :description="__(':name · created by :author', ['name' => $plan->mentee->name, 'author' => $plan->author->name])"
        :breadcrumbs="[__('Development plans') => route('plans.index'), $plan->title => null]">
        <x-slot:actions>
            <x-ui.badge :value="$plan->status" />
            @if ($canDiscuss)
                <flux:button size="sm" icon="chat-bubble-left-right" wire:click="discuss">{{ __('Discussion') }}</flux:button>
            @endif
            @if ($canUpdate)
                <flux:button size="sm" icon="pencil-square" wire:click="edit">{{ __('Edit') }}</flux:button>
            @endif
            @if ($canChangeStatus && $plan->status->transitions())
                <flux:dropdown>
                    <flux:button size="sm" icon:trailing="chevron-down">{{ __('Status') }}</flux:button>
                    <flux:menu>
                        @foreach ($plan->status->transitions() as $target)
                            <flux:menu.item wire:click="askStatus('{{ $target->value }}')">{{ match ($target) {
                                $statusEnum::Active => $plan->status === $statusEnum::Draft ? __('Activate and share') : __('Resume'),
                                $statusEnum::OnHold => __('Put on hold'),
                                $statusEnum::Completed => __('Close as completed'),
                                $statusEnum::Archived => __('Archive'),
                                default => $target->label(),
                            } }}</flux:menu.item>
                        @endforeach
                    </flux:menu>
                </flux:dropdown>
            @endif
        </x-slot:actions>
    </x-ui.page-header>

    @if ($plan->status === $statusEnum::Draft && ! $isMentee)
        <flux:callout icon="eye-slash" class="mb-6" :heading="__('Draft: not visible to the mentee yet.')" />
    @endif

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Targets and validated progress')" :padded="false"
                :description="__(':done of :total items completed — validated work and mentor assessments only.', ['done' => $progress['done'], 'total' => $progress['total']])">
                @if ($canUpdate)
                    <x-slot:actions><flux:button size="sm" icon="plus" wire:click="addItem">{{ __('Add item') }}</flux:button></x-slot:actions>
                @endif
                <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
                    <x-ui.progress :value="$progress['percent']" :label="__('Validated progress')" tone="success" />
                </div>
                @if ($plan->items->isEmpty())
                    <x-ui.empty-state icon="map" :heading="__('No item yet')" :description="__('Link development goals, target competencies, training, learning paths, practical tasks and projects.')" />
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($plan->items as $item)
                            @php($key = $item->item_type->value.':'.$item->item_id)
                            @php($info = $described[$key])
                            @php($done = $progress['items'][$key] ?? false)
                            <li class="flex items-start gap-3 px-5 py-3.5" wire:key="item-{{ $item->id }}">
                                <flux:icon :icon="$item->item_type->icon()" variant="outline" class="mt-0.5 size-5 shrink-0 text-zinc-400" />
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        @if ($info['url'])
                                            <a href="{{ $info['url'] }}" wire:navigate class="text-sm font-medium text-zinc-900 hover:underline dark:text-white">{{ $info['title'] }}</a>
                                        @else
                                            <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $info['title'] }}</span>
                                        @endif
                                        <flux:badge size="sm" color="zinc">{{ $item->item_type->label() }}</flux:badge>
                                        @if ($item->target_level)
                                            <flux:badge size="sm" color="blue">{{ __('Target: :level', ['level' => $item->target_level->value.' · '.$item->target_level->label()]) }}</flux:badge>
                                        @endif
                                    </div>
                                    <flux:text size="sm" class="mt-0.5">
                                        {{ $info['subtitle'] }}
                                        @if ($item->target_on) · {{ __('Target :date', ['date' => $item->target_on->isoFormat('ll')]) }} @endif
                                    </flux:text>
                                    @if ($item->note)<flux:text size="sm" class="mt-1">{{ $item->note }}</flux:text>@endif
                                    <flux:text size="sm" class="mt-1 text-zinc-400">{{ $item->item_type->rule() }}</flux:text>
                                </div>
                                @if ($done)
                                    <flux:badge size="sm" color="green" icon="check-circle">{{ __('Completed') }}</flux:badge>
                                @else
                                    <flux:badge size="sm" color="zinc">{{ __('Not yet') }}</flux:badge>
                                @endif
                                @if ($canUpdate)
                                    <flux:button size="sm" variant="ghost" icon="x-mark" wire:click="removeItem({{ $item->id }})" wire:confirm="{{ __('Remove this item from the plan? The linked record is not changed.') }}" :aria-label="__('Remove')" />
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>

            <x-ui.panel :heading="__('Feedback and recommendations')" :padded="false">
                @if ($canComment)
                    <form wire:submit="addNote" class="space-y-3 border-b border-zinc-200 px-5 py-4 dark:border-zinc-800">
                        <flux:textarea wire:model="note" rows="2" :label="$isMentee ? __('Your feedback') : __('Recommendation')" :placeholder="$isMentee ? __('How is the plan going for you?') : __('Advice or adjustment for the mentee')" />
                        <div class="flex justify-end"><flux:button size="sm" type="submit" variant="primary">{{ __('Send') }}</flux:button></div>
                    </form>
                @endif
                @if ($plan->notes->isEmpty())
                    <x-ui.empty-state icon="chat-bubble-left-right" :heading="__('No message yet')" :description="__('Mentee feedback and mentor recommendations appear here.')" />
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($plan->notes as $entry)
                            <li class="px-5 py-3.5" wire:key="note-{{ $entry->id }}">
                                <div class="flex items-center gap-2 text-sm">
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ $entry->author->name }}</span>
                                    <flux:badge size="sm" :color="$entry->kind === 'feedback' ? 'emerald' : 'blue'">{{ $entry->kind === 'feedback' ? __('Feedback') : __('Recommendation') }}</flux:badge>
                                    <span class="text-xs text-zinc-400">{{ $entry->created_at->diffForHumans() }}</span>
                                </div>
                                <flux:text size="sm" class="mt-1 whitespace-pre-line">{{ $entry->body }}</flux:text>
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>
        </div>

        <div class="space-y-6">
            <x-ui.panel :heading="__('Plan')">
                <dl class="space-y-4 text-sm">
                    @foreach (['description' => __('Description'), 'short_term_objectives' => __('Short-term objectives'), 'long_term_objectives' => __('Long-term objectives'), 'success_criteria' => __('Success criteria'), 'recommendations' => __('Mentor recommendations')] as $field => $label)
                        @if ($plan->{$field})
                            <div><dt class="text-zinc-500 dark:text-zinc-400">{{ $label }}</dt><dd class="mt-1 whitespace-pre-line text-zinc-900 dark:text-white">{{ $plan->{$field} }}</dd></div>
                        @endif
                    @endforeach
                    <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Period') }}</dt>
                        <dd class="mt-1 text-zinc-900 dark:text-white">{{ $plan->starts_on?->isoFormat('ll') ?? '—' }} → {{ $plan->target_on?->isoFormat('ll') ?? '—' }}
                            @if ($plan->isOverdue())<flux:badge size="sm" color="red" class="ms-1">{{ __('Overdue') }}</flux:badge>@endif</dd></div>
                    @if ($plan->initialAssessment)
                        <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Current competency assessment') }}</dt>
                            <dd class="mt-1"><flux:link :href="route('assessments.show', $plan->initialAssessment)" wire:navigate>{{ __('Assessment of :date', ['date' => $plan->initialAssessment->assessed_on->isoFormat('ll')]) }}</flux:link></dd></div>
                    @endif
                    @if ($plan->completed_at)
                        <div><dt class="text-zinc-500 dark:text-zinc-400">{{ __('Closed') }}</dt>
                            <dd class="mt-1 text-zinc-900 dark:text-white">{{ $plan->completed_at->isoFormat('ll') }} · {{ $plan->closer?->name }}</dd>
                            @if ($plan->closing_note)<dd class="mt-1 whitespace-pre-line text-zinc-600 dark:text-zinc-300">{{ $plan->closing_note }}</dd>@endif</div>
                    @endif
                </dl>
            </x-ui.panel>
        </div>
    </div>

    @if ($canUpdate)
        <flux:modal name="edit-plan" class="w-full max-w-2xl">
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ __('Edit development plan') }}</flux:heading>
                <flux:input wire:model="form.title" :label="__('Title')" required />
                <flux:textarea wire:model="form.description" :label="__('Description')" rows="2" />
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:textarea wire:model="form.short_term_objectives" :label="__('Short-term objectives')" rows="3" />
                    <flux:textarea wire:model="form.long_term_objectives" :label="__('Long-term objectives')" rows="3" />
                    <flux:textarea wire:model="form.success_criteria" :label="__('Success criteria')" rows="3" />
                    <flux:textarea wire:model="form.recommendations" :label="__('Mentor recommendations')" rows="3" />
                    <flux:input type="date" wire:model="form.starts_on" :label="__('Start date')" />
                    <flux:input type="date" wire:model="form.target_on" :label="__('Target completion date')" />
                </div>
                <flux:select wire:model="form.initial_assessment_id" :label="__('Current competency assessment')">
                    <flux:select.option value="">{{ __('None') }}</flux:select.option>
                    @foreach ($assessments as $option)
                        <flux:select.option :value="$option->id">{{ __('Assessment of :date', ['date' => $option->assessed_on->isoFormat('ll')]) }}</flux:select.option>
                    @endforeach
                </flux:select>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>

        <flux:modal name="plan-item" class="w-full max-w-lg">
            <form wire:submit="saveItem" class="space-y-5">
                <flux:heading size="lg">{{ __('Add to the plan') }}</flux:heading>
                <flux:select wire:model.live="itemType" :label="__('Type')">
                    @foreach ($itemTypes as $type)
                        @continue($type === \App\Enums\PlanItemType::LearningPath && $options['learning_path']->isEmpty())
                        <flux:select.option :value="$type->value">{{ $type->label() }}</flux:select.option>
                    @endforeach
                </flux:select>
                <flux:select wire:model="itemId" :label="__('Item')" required>
                    <flux:select.option value="">{{ __('Choose…') }}</flux:select.option>
                    @switch($itemType)
                        @case('goal') @foreach ($options['goal'] as $o)<flux:select.option :value="$o->id">{{ $o->title }}</flux:select.option>@endforeach @break
                        @case('skill') @foreach ($options['skill'] as $c) @foreach ($c->skills as $o)<flux:select.option :value="$o->id">{{ $c->name }} · {{ $o->name }}</flux:select.option>@endforeach @endforeach @break
                        @case('training') @foreach ($options['training'] as $o)<flux:select.option :value="$o->id">{{ $o->title }}</flux:select.option>@endforeach @break
                        @case('learning_path') @foreach ($options['learning_path'] as $o)<flux:select.option :value="$o->id">{{ $o->name }}</flux:select.option>@endforeach @break
                        @case('task') @foreach ($options['task'] as $o)<flux:select.option :value="$o->id">{{ $o->project?->name }} · {{ $o->title }}</flux:select.option>@endforeach @break
                        @case('project') @foreach ($options['project'] as $o)<flux:select.option :value="$o->id">{{ $o->name }}</flux:select.option>@endforeach @break
                    @endswitch
                </flux:select>
                @if ($itemType === 'goal' && $options['goal']->isEmpty())
                    <flux:text size="sm">{{ __('Create development goals on the mentee’s profile first.') }}</flux:text>
                @endif
                @if ($itemType === 'skill')
                    <flux:select wire:model="targetLevel" :label="__('Target level')">
                        @foreach ($levels as $level)<flux:select.option :value="$level->value">{{ $level->value }} · {{ $level->label() }}</flux:select.option>@endforeach
                    </flux:select>
                @endif
                @if (in_array($itemType, ['training', 'learning_path'], true) && $canAssign)
                    <flux:checkbox wire:model="assignNow" :label="__('Also assign it to the mentee now (already assigned training is skipped)')" />
                @endif
                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input type="date" wire:model="itemTargetOn" :label="__('Target date')" />
                    <flux:input wire:model="itemNote" :label="__('Note')" />
                </div>
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Add') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($canChangeStatus)
        <flux:modal name="plan-status" class="w-full max-w-md">
            <form wire:submit="changeStatus" class="space-y-5">
                <flux:heading size="lg">{{ __('Change the plan status?') }}</flux:heading>
                @if ($statusTarget)
                    <flux:text>{{ __('New status: :status', ['status' => \App\Enums\PlanStatus::from($statusTarget)->label()]) }}</flux:text>
                @endif
                @if ($statusTarget === 'completed')
                    <flux:textarea wire:model="closingNote" :label="__('Closing note')" rows="3" required :description="__('Closing the plan does not validate anything: progress comes from validated work.')" />
                @endif
                <flux:error name="status" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Confirm') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
