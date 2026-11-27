@props(['task'])

<button type="button" wire:click="$dispatch('open-task', { id: {{ $task->id }} })"
    {{ $attributes->class('block w-full rounded-lg border border-zinc-200 bg-white p-3 text-start shadow-xs transition-colors hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600') }}>
    <div class="flex items-start justify-between gap-2">
        <span class="text-sm font-medium text-zinc-900 dark:text-white">{{ $task->title }}</span>
        @if ($task->isBlocked())
            <flux:icon.exclamation-triangle variant="micro" class="mt-0.5 shrink-0 text-red-500" :title="__('Blocked')" />
        @endif
    </div>
    @if ($task->milestone)
        <div class="mt-1 truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $task->milestone->title }}</div>
    @endif
    <div class="mt-3 flex items-center gap-2">
        <x-ui.badge :value="$task->priority" />
        @if ($task->due_on)
            <span @class(['text-xs', 'font-medium text-red-600 dark:text-red-400' => $task->isOverdue(), 'text-zinc-500 dark:text-zinc-400' => ! $task->isOverdue()])>{{ $task->due_on->isoFormat('MMM D') }}</span>
        @endif
        <span class="ms-auto flex items-center gap-2 text-xs text-zinc-400">
            @if ($task->comments_count)
                <span class="flex items-center gap-0.5"><flux:icon.chat-bubble-left variant="micro" />{{ $task->comments_count }}</span>
            @endif
            @if ($task->attachments_count)
                <span class="flex items-center gap-0.5"><flux:icon.paper-clip variant="micro" />{{ $task->attachments_count }}</span>
            @endif
            @if ($task->assignees->isNotEmpty())
                <div class="flex gap-0.5">
                    @foreach ($task->assignees->take(3) as $assignee)
                        <flux:avatar size="xs" circle :name="$assignee->name" :initials="$assignee->initials()" :tooltip="$assignee->name" />
                    @endforeach
                </div>
            @endif
        </span>
    </div>
</button>
