<div>
    <x-ui.page-header
        :heading="$work->reviewTitle()"
        :description="$work->reviewContext()"
        :breadcrumbs="auth()->user()->can(\App\Enums\Permission::ReviewSubmissions->value) ? [__('Review center') => route('reviews.index'), $work->reviewTitle() => null] : []"
    >
        <x-slot:actions>
            <x-ui.badge :value="$submission->status" />
            <flux:button size="sm" variant="ghost" icon="arrow-top-right-on-square" :href="$work->workspaceUrl()" wire:navigate>{{ __('Open workspace') }}</flux:button>
        </x-slot:actions>
    </x-ui.page-header>

    <div class="grid gap-6 lg:grid-cols-3">
        <div class="space-y-6 lg:col-span-2">
            <x-ui.panel :heading="__('Submission')">
                @include('partials.submission-history', ['submissions' => collect([$submission])])
            </x-ui.panel>

            @if ($canReview)
                <x-ui.panel :heading="__('Your decision')" :description="__('Approving validates the work and counts it towards the mentee’s progress. Requesting changes sends it back with your feedback.')">
                    <div class="space-y-4">
                        <flux:textarea wire:model="feedback" :label="__('Feedback')" :description="__('Required when requesting changes. Shared with the mentee.')" rows="4" />
                        @error('decision')
                            <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                        @enderror
                        <div class="flex flex-wrap gap-2">
                            <flux:modal.trigger name="confirm-approve">
                                <flux:button variant="primary" icon="check">{{ __('Approve and validate') }}</flux:button>
                            </flux:modal.trigger>
                            <flux:button icon="arrow-uturn-left" wire:click="requestChanges">{{ __('Request changes') }}</flux:button>
                        </div>
                    </div>
                </x-ui.panel>

                <x-ui.confirm-dialog name="confirm-approve" :heading="__('Validate this work?')" :description="__('The decision is recorded with your name and the date, and cannot be changed afterwards.')">
                    <flux:button variant="primary" wire:click="approve">{{ __('Approve and validate') }}</flux:button>
                </x-ui.confirm-dialog>
            @endif

            @if ($history->isNotEmpty())
                <x-ui.panel :heading="__('Previous submissions')">
                    @include('partials.submission-history', ['submissions' => $history])
                </x-ui.panel>
            @endif
        </div>

        <x-ui.panel :heading="__('Work')">
            <dl class="space-y-4 text-sm">
                @if ($work instanceof \App\Models\Task)
                    <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Project') }}</dt><dd class="mt-1 font-medium">{{ $work->project->name }}</dd></div>
                    <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Assignees') }}</dt><dd class="mt-1">{{ $work->assignees->pluck('name')->join(', ') ?: '—' }}</dd></div>
                    @if ($work->milestone)
                        <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Milestone') }}</dt><dd class="mt-1">{{ $work->milestone->title }}</dd></div>
                    @endif
                    @if ($work->description)
                        <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Description') }}</dt><dd class="mt-1 whitespace-pre-line text-zinc-700 dark:text-zinc-300">{{ $work->description }}</dd></div>
                    @endif
                    @php($skills = $work->skills)
                @else
                    <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Mentee') }}</dt><dd class="mt-1 font-medium">{{ $work->mentee->name }}</dd></div>
                    <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Type') }}</dt><dd class="mt-1">{{ $work->training->type->label() }}</dd></div>
                    @if ($work->training->resource_url)
                        <div><dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Resource') }}</dt><dd class="mt-1"><flux:link :href="$work->training->resource_url" target="_blank" rel="noopener noreferrer">{{ $work->training->resource_url }}</flux:link></dd></div>
                    @endif
                    @php($skills = $work->training->skills)
                @endif
                <div>
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Due date') }}</dt>
                    <dd class="mt-1">{{ $work->due_on?->isoFormat('ll') ?? '—' }}</dd>
                </div>
                <div>
                    <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Skills') }}</dt>
                    <dd class="mt-1 flex flex-wrap gap-1">
                        @forelse ($skills as $skill)
                            <flux:badge size="sm">{{ $skill->name }}</flux:badge>
                        @empty
                            <span class="text-zinc-400">—</span>
                        @endforelse
                    </dd>
                </div>
            </dl>
            <flux:text size="sm" class="mt-5">{{ __('Competency levels are not changed by validation. Assess them explicitly on the mentee profile.') }}</flux:text>
        </x-ui.panel>
    </div>
</div>
