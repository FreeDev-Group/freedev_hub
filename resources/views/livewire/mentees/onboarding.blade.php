@php($o = $onboarding)
<div class="space-y-6">
    <x-ui.panel :heading="__('Onboarding checklist')" :padded="false"
        :description="$o->backfilled ? __('This account existed before the onboarding checklist; it is recorded as completed.') : ($o->due_on ? __('Started :start · expected by :due', ['start' => $o->started_at->isoFormat('ll'), 'due' => $o->due_on->isoFormat('ll')]) : null)">
        <x-slot:actions>
            @if ($o->isCompleted())
                <flux:badge size="sm" color="green" icon="check-circle">{{ __('Completed') }}</flux:badge>
            @elseif ($o->isDelayed())
                <flux:badge size="sm" color="red" icon="clock">{{ __('Delayed') }}</flux:badge>
            @else
                <flux:badge size="sm" color="blue">{{ __('In progress') }}</flux:badge>
            @endif
        </x-slot:actions>

        <div class="border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
            <x-ui.progress :value="$checklist['percent']" :label="__('Onboarding progress')" />
            <flux:text size="sm" class="mt-1">{{ __(':done of :total required steps completed', ['done' => $checklist['done'], 'total' => $checklist['total']]) }}</flux:text>
        </div>

        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($checklist['rows'] as $row)
                @php($step = $row['step'])
                <li @class(['flex items-start gap-3 px-5 py-3.5', 'opacity-60' => ! $row['applicable']]) wire:key="step-{{ $step->id }}">
                    <flux:icon :icon="$row['done'] ? 'check-circle' : 'minus-circle'" variant="solid" @class(['mt-0.5 size-5 shrink-0', 'text-emerald-500' => $row['done'], 'text-zinc-300 dark:text-zinc-600' => ! $row['done']]) />
                    <div class="min-w-0 flex-1">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __($step->title) }}</span>
                            @unless ($step->is_required)
                                <flux:badge size="sm" color="zinc">{{ __('Optional') }}</flux:badge>
                            @endunless
                            @unless ($row['applicable'])
                                <flux:badge size="sm" color="zinc">{{ __('Not required for this learning path') }}</flux:badge>
                            @endunless
                        </div>
                        @if ($step->description)
                            <flux:text size="sm" class="mt-0.5">{{ __($step->description) }}</flux:text>
                        @endif
                        <flux:text size="sm" class="mt-1 text-zinc-400">
                            {{ $step->mode->label() }}
                            @if ($row['completed_at'])
                                · {{ __('Done :date', ['date' => $row['completed_at']->isoFormat('ll')]) }}
                                @if ($row['completer']) · {{ $row['completer']->name }} @endif
                            @elseif ($row['done'])
                                · {{ __('Verified on the platform') }}
                            @endif
                        </flux:text>
                    </div>
                    @if (! $row['done'] && $row['applicable'] && ! $o->isCompleted())
                        @if (($step->mode === \App\Enums\OnboardingStepMode::Mentee && $isMentee) || ($step->mode === \App\Enums\OnboardingStepMode::Mentor && $canManage))
                            <flux:button size="sm" wire:click="complete({{ $step->id }})" wire:loading.attr="disabled">{{ __('Mark as done') }}</flux:button>
                        @endif
                    @endif
                </li>
            @endforeach

            <li class="flex items-start gap-3 px-5 py-3.5">
                <flux:icon :icon="$o->isCompleted() ? 'check-circle' : 'minus-circle'" variant="solid" @class(['mt-0.5 size-5 shrink-0', 'text-emerald-500' => $o->isCompleted(), 'text-zinc-300 dark:text-zinc-600' => ! $o->isCompleted()]) />
                <div class="min-w-0 flex-1">
                    <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ __('Mentor onboarding approval') }}</span>
                    <flux:text size="sm" class="mt-0.5">{{ __('The mentor confirms the onboarding once every required step is done. It does not validate any competency.') }}</flux:text>
                    @if ($o->isCompleted() && ! $o->backfilled)
                        <flux:text size="sm" class="mt-1 text-zinc-400">{{ __('Approved :date', ['date' => $o->completed_at->isoFormat('ll')]) }} @if ($o->approver) · {{ $o->approver->name }} @endif</flux:text>
                        @if ($o->approval_note)
                            <flux:text size="sm" class="mt-1 whitespace-pre-line">{{ $o->approval_note }}</flux:text>
                        @endif
                    @endif
                </div>
                @if ($canManage && ! $o->isCompleted())
                    <flux:modal.trigger name="approve-onboarding">
                        <flux:button size="sm" :variant="$checklist['ready'] ? 'primary' : 'filled'" :disabled="! $checklist['ready']">{{ __('Approve') }}</flux:button>
                    </flux:modal.trigger>
                @endif
            </li>
        </ul>
        <div class="px-5 pb-3"><flux:error name="step" /></div>
    </x-ui.panel>

    @if ($canManage && ! $o->isCompleted())
        <x-ui.panel :heading="__('GitHub requirement')">
            <div class="flex items-start justify-between gap-4">
                <flux:text size="sm">{{ $o->requires_github
                    ? __('The mentee’s learning path uses GitHub: connecting an account is a required step.')
                    : __('GitHub is not required for this mentee’s learning path; the step is skipped.') }}</flux:text>
                <flux:button size="sm" wire:click="toggleGitHub">{{ $o->requires_github ? __('Not required') : __('Require GitHub') }}</flux:button>
            </div>
        </x-ui.panel>

        <flux:modal name="approve-onboarding" class="w-full max-w-md">
            <form wire:submit="approve" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Approve onboarding?') }}</flux:heading>
                    <flux:text class="mt-2">{{ __(':name will be notified. Competency levels are not changed.', ['name' => $mentee->name]) }}</flux:text>
                </div>
                <flux:textarea wire:model="approvalNote" :label="__('Note (optional)')" rows="3" />
                <flux:error name="approval" />
                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Approve onboarding') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
