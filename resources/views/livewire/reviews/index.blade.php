<div>
    <x-ui.page-header :heading="__('Review center')" :description="__('Validate completed tasks and training. Only validated work counts towards mentee progress.')" />

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:radio.group wire:model.live="tab" variant="segmented" size="sm" :aria-label="__('View')">
                <flux:radio value="pending" :label="__('Pending (:count)', ['count' => $pendingCount])" />
                <flux:radio value="reviewed" :label="__('Reviewed by me')" />
            </flux:radio.group>
            <flux:select wire:model.live="type" class="sm:max-w-44" :aria-label="__('Type')">
                <flux:select.option value="">{{ __('Tasks and training') }}</flux:select.option>
                <flux:select.option value="task">{{ __('Tasks') }}</flux:select.option>
                <flux:select.option value="training_assignment">{{ __('Training') }}</flux:select.option>
            </flux:select>
            <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search by mentee')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
            <flux:select wire:model.live="order" class="sm:max-w-44" :aria-label="__('Sort')">
                <flux:select.option value="">{{ $tab === 'pending' ? __('Oldest first') : __('Newest first') }}</flux:select.option>
                <flux:select.option value="{{ $tab === 'pending' ? 'newest' : 'oldest' }}">{{ $tab === 'pending' ? __('Newest first') : __('Oldest first') }}</flux:select.option>
            </flux:select>
            @if ($filtered)
                <flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>
            @endif
        </x-ui.toolbar>

        @if ($submissions->isEmpty())
            @if ($filtered)
                <x-ui.empty-state icon="magnifying-glass" :heading="__('No matching submissions')" :description="__('Try a different search or clear the filters.')" />
            @elseif ($tab === 'pending')
                <x-ui.empty-state icon="check-badge" :heading="__('Nothing to review')" :description="__('Work submitted by your mentees and project members will wait here for validation.')" />
            @else
                <x-ui.empty-state icon="clock" :heading="__('No reviews yet')" :description="__('Your decisions will be listed here.')" />
            @endif
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($submissions as $submission)
                    <li wire:key="submission-{{ $submission->id }}">
                        <a href="{{ route('reviews.show', $submission) }}" wire:navigate class="flex flex-col gap-2 px-5 py-4 hover:bg-zinc-50 sm:flex-row sm:items-center sm:gap-4 dark:hover:bg-zinc-800/40">
                            <flux:avatar size="sm" circle :name="$submission->submitter->name" :initials="$submission->submitter->initials()" class="hidden sm:flex" />
                            <div class="min-w-0 flex-1">
                                <div class="flex flex-wrap items-center gap-2">
                                    <span class="font-medium text-zinc-900 dark:text-white">{{ $submission->submittable->reviewTitle() }}</span>
                                    <flux:badge size="sm" :icon="$submission->submittable_type === 'task' ? 'folder' : 'academic-cap'">{{ $submission->submittable->reviewContext() }}</flux:badge>
                                </div>
                                <div class="mt-0.5 text-xs text-zinc-500 dark:text-zinc-400">
                                    {{ $submission->submitter->name }} · {{ $submission->submitted_at->diffForHumans() }} · {{ trans_choice(':count evidence item|:count evidence items', $submission->evidences_count) }}
                                </div>
                            </div>
                            @if ($tab === 'reviewed')
                                <x-ui.badge :value="$submission->review->decision" />
                            @else
                                <span class="text-sm font-medium text-accent-content">{{ __('Review') }} →</span>
                            @endif
                        </a>
                    </li>
                @endforeach
            </ul>
            <x-ui.pagination :paginator="$submissions" />
        @endif
    </x-ui.panel>
</div>
