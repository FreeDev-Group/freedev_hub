<div>
    <flux:modal name="task-panel" flyout class="w-full md:w-[36rem]">
        @if ($editing)
            <form wire:submit="save" class="space-y-5">
                <flux:heading size="lg">{{ $task ? __('Edit task') : __('New task') }}</flux:heading>

                <flux:input wire:model="title" :label="__('Title')" required />
                <flux:textarea wire:model="description" :label="__('Description')" rows="4" />

                <div class="grid gap-5 sm:grid-cols-3">
                    <flux:select wire:model="priority" :label="__('Priority')">
                        @foreach ($priorities as $option)
                            <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                        @endforeach
                    </flux:select>
                    <flux:input wire:model="due_on" :label="__('Due date')" type="date" />
                    <flux:select wire:model="milestone_id" :label="__('Milestone')">
                        <flux:select.option value="">{{ __('None') }}</flux:select.option>
                        @foreach ($milestones as $option)
                            <flux:select.option :value="$option->id">{{ $option->title }}</flux:select.option>
                        @endforeach
                    </flux:select>
                </div>

                <flux:fieldset>
                    <flux:legend>{{ __('Assignees') }}</flux:legend>
                    @if ($mentees->isEmpty())
                        <flux:text size="sm">{{ __('Add mentees to the project in Settings to assign tasks.') }}</flux:text>
                    @else
                        <flux:checkbox.group wire:model="assignee_ids" class="grid gap-2 sm:grid-cols-2">
                            @foreach ($mentees as $option)
                                <flux:checkbox :value="(string) $option->id" :label="$option->name" />
                            @endforeach
                        </flux:checkbox.group>
                    @endif
                    <flux:error name="assignee_ids.*" />
                </flux:fieldset>

                <flux:fieldset>
                    <flux:legend>{{ __('Skills practised') }}</flux:legend>
                    @if ($categories->flatMap->skills->isEmpty())
                        <flux:text size="sm">{{ __('No skills defined yet.') }}</flux:text>
                    @else
                        <flux:checkbox.group wire:model="skill_ids" class="max-h-48 space-y-3 overflow-y-auto rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
                            @foreach ($categories->filter(fn ($c) => $c->skills->isNotEmpty()) as $category)
                                <div>
                                    <div class="mb-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $category->name }}</div>
                                    <div class="grid gap-1.5 sm:grid-cols-2">
                                        @foreach ($category->skills as $option)
                                            <flux:checkbox :value="(string) $option->id" :label="$option->name" />
                                        @endforeach
                                    </div>
                                </div>
                            @endforeach
                        </flux:checkbox.group>
                    @endif
                </flux:fieldset>

                <div class="flex justify-end gap-2">
                    <flux:button variant="ghost" wire:click="cancelEdit">{{ __('Cancel') }}</flux:button>
                    <flux:button variant="primary" type="submit">{{ $task ? __('Save changes') : __('Create task') }}</flux:button>
                </div>
            </form>
        @elseif ($task)
            <div class="space-y-6">
                <div class="pe-8">
                    <div class="mb-2 flex flex-wrap items-center gap-2">
                        <x-ui.badge :value="$task->status" />
                        <x-ui.badge :value="$task->priority" />
                        @if ($task->isOverdue())
                            <flux:badge size="sm" color="red" icon="clock">{{ __('Overdue') }}</flux:badge>
                        @endif
                    </div>
                    <flux:heading size="lg">{{ $task->title }}</flux:heading>
                    <flux:text size="sm" class="mt-1">{{ __('Created by :name, :date', ['name' => $task->author?->name ?? '—', 'date' => $task->created_at->isoFormat('ll')]) }}</flux:text>
                </div>

                @error('task')
                    <flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" />
                @enderror

                @php($latestReview = $task->submissions->first()?->review)
                @if ($task->status === \App\Enums\WorkStatus::ChangesRequested && $latestReview)
                    <flux:callout variant="warning" icon="arrow-uturn-left">
                        <flux:callout.heading>{{ __('Changes requested by :name', ['name' => $latestReview->reviewer->name]) }}</flux:callout.heading>
                        <flux:callout.text class="whitespace-pre-line">{{ $latestReview->feedback }}</flux:callout.text>
                    </flux:callout>
                @elseif ($task->status === \App\Enums\WorkStatus::Validated)
                    <flux:callout variant="success" icon="check-badge" :heading="__('Validated by :name on :date', ['name' => $latestReview?->reviewer->name ?? '—', 'date' => $task->validated_at?->isoFormat('ll')])" />
                @endif

                <div class="flex flex-wrap gap-2">
                    @if ($canWork && $task->status === \App\Enums\WorkStatus::Assigned)
                        <flux:button size="sm" icon="play" wire:click="setStatus('in_progress')">{{ __('Start') }}</flux:button>
                    @endif
                    @if ($canSubmit && $task->status === \App\Enums\WorkStatus::InProgress)
                        <flux:button size="sm" variant="primary" icon="paper-airplane" wire:click="$dispatch('open-submission', { type: 'task', id: {{ $task->id }} })">{{ __('Submit for review') }}</flux:button>
                    @endif
                    @if ($canSubmit && $task->status === \App\Enums\WorkStatus::ChangesRequested)
                        <flux:button size="sm" variant="primary" icon="play" wire:click="resume">{{ __('Resume work') }}</flux:button>
                    @endif
                    @if ($canWork && $task->status === \App\Enums\WorkStatus::InProgress)
                        <flux:button size="sm" variant="ghost" icon="arrow-uturn-left" wire:click="setStatus('assigned')">{{ __('Move back to assigned') }}</flux:button>
                    @endif
                    @if ($pendingSubmission)
                        @can('review', $pendingSubmission)
                            <flux:button size="sm" variant="primary" icon="check-badge" :href="route('reviews.show', $pendingSubmission)" wire:navigate>{{ __('Review submission') }}</flux:button>
                        @endcan
                    @endif
                </div>

                @if ($task->description)
                    <div class="whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $task->description }}</div>
                @endif

                <dl class="grid grid-cols-2 gap-4 text-sm">
                    <div>
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Assignees') }}</dt>
                        <dd class="mt-1 text-zinc-900 dark:text-white">{{ $task->assignees->pluck('name')->join(', ') ?: __('Unassigned') }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Due date') }}</dt>
                        <dd class="mt-1 text-zinc-900 dark:text-white">{{ $task->due_on?->isoFormat('ll') ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Milestone') }}</dt>
                        <dd class="mt-1 text-zinc-900 dark:text-white">{{ $task->milestone?->title ?? '—' }}</dd>
                    </div>
                    <div>
                        <dt class="text-xs text-zinc-500 dark:text-zinc-400">{{ __('Skills practised') }}</dt>
                        <dd class="mt-1 flex flex-wrap gap-1">
                            @forelse ($task->skills as $skill)
                                <flux:badge size="sm">{{ $skill->name }}</flux:badge>
                            @empty
                                <span class="text-zinc-400">—</span>
                            @endforelse
                        </dd>
                    </div>
                </dl>

                {{-- Blocker --}}
                @if ($task->isBlocked())
                    <flux:callout variant="danger" icon="exclamation-triangle">
                        <flux:callout.heading>{{ __('Blocked since :date', ['date' => $task->blocked_at->isoFormat('ll')]) }}</flux:callout.heading>
                        <flux:callout.text class="whitespace-pre-line">{{ $task->blocked_reason }}</flux:callout.text>
                        @if ($canWork)
                            <x-slot name="actions">
                                <flux:button size="sm" wire:click="clearBlocker">{{ __('Mark as resolved') }}</flux:button>
                            </x-slot>
                        @endif
                    </flux:callout>
                @elseif ($canWork && in_array($task->status, $movable, true))
                    <details class="group rounded-lg border border-zinc-200 dark:border-zinc-700">
                        <summary class="flex cursor-pointer items-center gap-2 px-4 py-2.5 text-sm font-medium text-zinc-700 dark:text-zinc-300">
                            <flux:icon.exclamation-triangle variant="micro" class="text-amber-500" />{{ __('Report a blocker') }}
                        </summary>
                        <form wire:submit="saveBlocker" class="space-y-3 border-t border-zinc-200 p-4 dark:border-zinc-700">
                            <flux:textarea wire:model="blocked_reason" :label="__('What is blocking you?')" rows="2" />
                            <flux:button size="sm" type="submit">{{ __('Report blocker') }}</flux:button>
                        </form>
                    </details>
                @endif

                {{-- Attachments --}}
                <section>
                    <flux:heading level="3" class="mb-2">{{ __('Attachments') }}</flux:heading>
                    @if ($task->attachments->isEmpty())
                        <flux:text size="sm">{{ __('No files attached.') }}</flux:text>
                    @else
                        <ul class="divide-y divide-zinc-100 rounded-lg border border-zinc-200 dark:divide-zinc-800 dark:border-zinc-700">
                            @foreach ($task->attachments as $attachment)
                                <li class="flex items-center gap-3 px-3 py-2 text-sm" wire:key="att-{{ $attachment->id }}">
                                    <flux:icon.paper-clip variant="micro" class="shrink-0 text-zinc-400" />
                                    <a href="{{ route('attachments.show', $attachment) }}" class="min-w-0 flex-1 truncate text-zinc-800 hover:underline dark:text-zinc-200">{{ $attachment->original_name }}</a>
                                    <span class="shrink-0 text-xs text-zinc-500">{{ $attachment->humanSize() }}</span>
                                    @can('delete', $attachment)
                                        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="deleteAttachment({{ $attachment->id }})" wire:confirm="{{ __('Remove this file?') }}" :aria-label="__('Remove')" />
                                    @endcan
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($canWork)
                        <div class="mt-3">
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-zinc-300 px-3 py-2 text-sm text-zinc-600 hover:border-zinc-400 dark:border-zinc-600 dark:text-zinc-300">
                                <flux:icon.arrow-up-tray variant="micro" />
                                <span wire:loading.remove wire:target="upload">{{ __('Attach a file') }}</span>
                                <span wire:loading wire:target="upload">{{ __('Uploading…') }}</span>
                                <input type="file" wire:model="upload" class="sr-only" accept=".{{ str_replace(',', ',.', $mimes) }}">
                            </label>
                            <flux:text size="sm" class="mt-1">{{ __('Up to 10 MB. PDF, images, text, office documents or ZIP.') }}</flux:text>
                            <flux:error name="file" />
                            <flux:error name="upload" />
                        </div>
                    @endif
                </section>

                {{-- Submissions --}}
                @if ($task->submissions->isNotEmpty())
                    <section>
                        <flux:heading level="3" class="mb-3">{{ __('Submissions') }}</flux:heading>
                        @include('partials.submission-history', ['submissions' => $task->submissions])
                    </section>
                @endif

                {{-- Comments --}}
                <section>
                    <flux:heading level="3" class="mb-3">{{ __('Comments') }}</flux:heading>
                    @if ($task->comments->isEmpty())
                        <flux:text size="sm">{{ __('No comments yet.') }}</flux:text>
                    @else
                        <ul class="space-y-4">
                            @foreach ($task->comments as $entry)
                                <li class="flex gap-3" wire:key="comment-{{ $entry->id }}">
                                    <flux:avatar size="xs" :name="$entry->author->name" :initials="$entry->author->initials()" />
                                    <div class="min-w-0 flex-1">
                                        <div class="text-xs text-zinc-500 dark:text-zinc-400"><span class="font-medium text-zinc-800 dark:text-zinc-200">{{ $entry->author->name }}</span> · {{ $entry->created_at->diffForHumans() }}</div>
                                        <p class="mt-0.5 whitespace-pre-line text-sm text-zinc-700 dark:text-zinc-300">{{ $entry->body }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ul>
                    @endif
                    @if ($canComment)
                        <form wire:submit="addComment" class="mt-4 space-y-2">
                            <flux:textarea wire:model="comment" :placeholder="__('Write a comment…')" rows="2" :aria-label="__('Comment')" />
                            <flux:error name="body" />
                            <flux:button size="sm" type="submit">{{ __('Comment') }}</flux:button>
                        </form>
                    @endif
                </section>

                @if ($canEdit)
                    <div class="flex items-center justify-between gap-2 border-t border-zinc-200 pt-4 dark:border-zinc-700">
                        <flux:button size="sm" icon="pencil-square" wire:click="edit">{{ __('Edit task') }}</flux:button>
                        @if (in_array($task->status, $movable, true))
                            <flux:button size="sm" variant="ghost" icon="trash" class="text-red-600!" wire:click="delete" wire:confirm="{{ __('Delete this task with its comments and files?') }}">{{ __('Delete') }}</flux:button>
                        @endif
                    </div>
                @endif
            </div>
        @endif
    </flux:modal>
</div>
