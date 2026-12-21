@php($mentor = $mentee->activeMentorship?->mentor)
<div>
    <x-ui.page-header
        :heading="$mentee->name"
        :description="$mentee->email"
        :breadcrumbs="auth()->user()->can('viewAny', \App\Models\Mentorship::class)
            ? [__('Mentorships') => route('admin.mentorships.index'), $mentee->name => null]
            : (auth()->user()->is($mentee) ? [] : [__('Mentees') => route('mentees.index'), $mentee->name => null])"
    >
        <x-slot:actions>
            @if ($canMessage)
                <flux:button size="sm" icon="chat-bubble-left-right" wire:click="message">{{ __('Message') }}</flux:button>
            @endif
            <flux:button size="sm" icon="chart-bar" :href="route('progress.show', $mentee)" wire:navigate>{{ __('Progress card') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" class="mb-6 w-fit max-w-full overflow-x-auto" :aria-label="__('Sections')">
        <flux:radio value="overview" :label="__('Overview')" />
        <flux:radio value="onboarding" :label="__('Onboarding')" />
        <flux:radio value="assessments" :label="__('Initial assessment')" />
        <flux:radio value="plans" :label="__('Development plans')" />
        <flux:radio value="competencies" :label="__('Competencies')" />
        <flux:radio value="training" :label="__('Training')" />
    </flux:radio.group>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
        @if ($tab === 'onboarding')
            @livewire(\App\Livewire\Mentees\Onboarding::class, ['mentee' => $mentee], key('onboarding-'.$mentee->id))
        @elseif ($tab === 'assessments')
            @livewire(\App\Livewire\Mentees\Assessments::class, ['mentee' => $mentee], key('assessments-'.$mentee->id))
        @elseif ($tab === 'plans')
            @livewire(\App\Livewire\Mentees\Plans::class, ['mentee' => $mentee], key('plans-'.$mentee->id))
        @elseif ($tab === 'competencies')
            @livewire(\App\Livewire\Mentees\Competencies::class, ['mentee' => $mentee], key('competencies-'.$mentee->id))
        @elseif ($tab === 'training')
            @livewire(\App\Livewire\Mentees\Trainings::class, ['mentee' => $mentee], key('trainings-'.$mentee->id))
        @else
            <x-ui.panel :heading="__('Development goals')" :padded="false">
                @if ($canManageGoals)
                    <x-slot:actions>
                        <flux:button size="sm" icon="plus" wire:click="createGoal">{{ __('Add goal') }}</flux:button>
                    </x-slot:actions>
                @endif

                @if ($goals->isEmpty())
                    <x-ui.empty-state icon="flag" :heading="__('No development goals yet')" :description="__('Goals set by the mentor appear here with their due dates and status.')" />
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($goals as $goal)
                            <li class="flex items-start gap-4 px-5 py-4" wire:key="goal-{{ $goal->id }}">
                                <div class="min-w-0 flex-1">
                                    <div class="flex flex-wrap items-center gap-2">
                                        <span @class(['font-medium', 'text-zinc-900 dark:text-white' => ! $goal->status->isClosed(), 'text-zinc-500 line-through' => $goal->status === \App\Enums\GoalStatus::Dropped, 'text-zinc-500' => $goal->status === \App\Enums\GoalStatus::Achieved])>{{ $goal->title }}</span>
                                        <x-ui.badge :value="$goal->status" />
                                        @if ($goal->isOverdue())
                                            <flux:badge size="sm" color="red" icon="clock">{{ __('Overdue') }}</flux:badge>
                                        @endif
                                    </div>
                                    @if ($goal->description)
                                        <flux:text size="sm" class="mt-1 whitespace-pre-line">{{ $goal->description }}</flux:text>
                                    @endif
                                    <flux:text size="sm" class="mt-1.5 text-zinc-400">
                                        @if ($goal->achieved_at)
                                            {{ __('Achieved :date', ['date' => $goal->achieved_at->isoFormat('ll')]) }}
                                        @elseif ($goal->due_on)
                                            {{ __('Due :date', ['date' => $goal->due_on->isoFormat('ll')]) }}
                                        @else
                                            {{ __('No due date') }}
                                        @endif
                                        @if ($goal->author)
                                            · {{ __('Set by :name', ['name' => $goal->author->name]) }}
                                        @endif
                                    </flux:text>
                                </div>
                                @if ($canManageGoals)
                                    <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="editGoal({{ $goal->id }})" :aria-label="__('Edit goal')" />
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>

            @feature('weekly_reports')
            <x-ui.panel :heading="__('Weekly reports')" :description="__('Most recent 12 weeks.')" :padded="false">
                @if ($reports->isEmpty())
                    <x-ui.empty-state icon="document-text" :heading="__('No weekly reports yet')" :description="__('Reports submitted by the mentee each week appear here.')" />
                @else
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($reports as $report)
                            <li class="px-5 py-4" wire:key="report-{{ $report->id }}">
                                @include('partials.weekly-report', ['report' => $report])

                                @if ($canReview)
                                    <div class="mt-3">
                                        <flux:button size="sm" :variant="$report->isReviewed() ? 'ghost' : 'filled'" icon="chat-bubble-left-ellipsis" wire:click="reviewReport({{ $report->id }})">
                                            {{ $report->isReviewed() ? __('Edit feedback') : __('Give feedback') }}
                                        </flux:button>
                                    </div>
                                @endif
                            </li>
                        @endforeach
                    </ul>
                @endif
            </x-ui.panel>
            @endfeature
        @endif
        </div>

        <div class="space-y-6">
            <x-ui.panel :heading="__('Mentorship')">
                <dl class="space-y-4 text-sm">
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Mentor') }}</dt>
                        <dd class="mt-1 font-medium text-zinc-900 dark:text-white">{{ $mentor?->name ?? __('Not assigned') }}</dd>
                    </div>
                    <div>
                        <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Cohort') }}</dt>
                        <dd class="mt-1 font-medium text-zinc-900 dark:text-white">{{ $mentee->cohort?->name ?? '—' }}</dd>
                    </div>
                    @if ($mentee->activeMentorship)
                        <div>
                            <dt class="text-zinc-500 dark:text-zinc-400">{{ __('Mentored since') }}</dt>
                            <dd class="mt-1 font-medium text-zinc-900 dark:text-white">{{ $mentee->activeMentorship->started_at->isoFormat('ll') }}</dd>
                        </div>
                    @endif
                </dl>
            </x-ui.panel>

            <x-ui.panel :heading="__('Assignment history')">
                @if ($history->isEmpty())
                    <flux:text size="sm">{{ __('No mentor has been assigned yet.') }}</flux:text>
                @else
                    <ol class="relative space-y-5 border-s border-zinc-200 ps-5 dark:border-zinc-700">
                        @foreach ($history as $entry)
                            <li class="relative">
                                <span @class(['absolute -start-[1.6rem] top-1 size-2.5 rounded-full ring-4 ring-white dark:ring-zinc-900', 'bg-accent' => $entry->isActive(), 'bg-zinc-300 dark:bg-zinc-600' => ! $entry->isActive()])></span>
                                <div class="text-sm font-medium text-zinc-900 dark:text-white">{{ $entry->mentor->name }}</div>
                                <div class="text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $entry->started_at->isoFormat('ll') }} – {{ $entry->ended_at?->isoFormat('ll') ?? __('present') }}
                                </div>
                                @if ($entry->end_reason)
                                    <div class="mt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ $entry->end_reason }}</div>
                                @endif
                            </li>
                        @endforeach
                    </ol>
                @endif
            </x-ui.panel>
        </div>
    </div>

    @if ($canManageGoals)
        <flux:modal name="goal-form" class="w-full max-w-lg">
            <form wire:submit="saveGoal" class="space-y-5">
                <flux:heading size="lg">{{ $editingGoalId ? __('Edit goal') : __('New development goal') }}</flux:heading>

                <flux:input wire:model="title" :label="__('Goal')" required />
                <flux:textarea wire:model="description" :label="__('Details')" rows="3" />

                <div class="grid gap-5 sm:grid-cols-2">
                    <flux:input wire:model="due_on" :label="__('Due date')" type="date" />
                    <flux:select wire:model="goalStatus" :label="__('Status')">
                        @foreach ($statuses as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>
                <flux:error name="status" />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif

    @if ($canReview)
        <flux:modal name="report-feedback" class="w-full max-w-lg">
            <form wire:submit="saveFeedback" class="space-y-5">
                <flux:heading size="lg">{{ __('Feedback on weekly report') }}</flux:heading>
                <flux:textarea wire:model="feedback" :label="__('Feedback')" rows="5" required />

                <div class="flex justify-end gap-2">
                    <flux:modal.close>
                        <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
                    </flux:modal.close>
                    <flux:button variant="primary" type="submit">{{ __('Save feedback') }}</flux:button>
                </div>
            </form>
        </flux:modal>
    @endif
</div>
