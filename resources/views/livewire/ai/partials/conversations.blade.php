{{-- Conversation history (desktop column and mobile flyout). --}}
<div class="flex h-full min-h-0 flex-col">
    <div class="p-3">
        <flux:button :href="route('ai.index')" wire:navigate icon="plus" class="w-full justify-start">{{ __('New conversation') }}</flux:button>
    </div>

    <nav class="min-h-0 flex-1 overflow-y-auto px-2 pb-3" aria-label="{{ __('Conversations') }}">
        @forelse ($this->conversations as $item)
            <div wire:key="conv-{{ $prefix }}-{{ $item->id }}" @class([
                'group flex items-center gap-1 rounded-lg pe-1 text-sm',
                'bg-zinc-100 text-zinc-900 dark:bg-zinc-800 dark:text-white' => $item->id === $conversationId,
                'text-zinc-600 hover:bg-zinc-50 hover:text-zinc-900 dark:text-zinc-400 dark:hover:bg-zinc-800/60 dark:hover:text-white' => $item->id !== $conversationId,
            ])>
                <a href="{{ route('ai.index', $item->id) }}" wire:navigate class="min-w-0 flex-1 truncate px-2.5 py-2"
                    @if ($item->id === $conversationId) aria-current="page" @endif title="{{ $item->title }}">
                    {{ $item->title }}
                </a>
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="xs" variant="ghost" icon="ellipsis-horizontal" :aria-label="__('Conversation actions')" class="opacity-100 lg:opacity-0 lg:group-hover:opacity-100 lg:focus:opacity-100" />
                    <flux:menu>
                        <flux:menu.item icon="pencil-square" wire:click="startRename({{ $item->id }})">{{ __('Rename') }}</flux:menu.item>
                        <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $item->id }})">{{ __('Delete') }}</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            </div>
        @empty
            <flux:text size="sm" class="px-2.5 py-2">{{ __('No conversations yet.') }}</flux:text>
        @endforelse
    </nav>

    @if ($this->conversations->isNotEmpty())
        <div class="border-t border-zinc-200 p-2 dark:border-zinc-800">
            @if ($retentionDays > 0)
                <p class="px-2.5 pb-1 pt-1 text-xs text-zinc-500 dark:text-zinc-400">{{ trans_choice('Conversations inactive for :count day are deleted automatically.|Conversations inactive for :count days are deleted automatically.', $retentionDays, ['count' => $retentionDays]) }}</p>
            @endif
            <flux:modal.trigger name="ai-delete-all">
                <flux:button size="sm" variant="ghost" icon="trash" class="w-full justify-start">{{ __('Delete all conversations') }}</flux:button>
            </flux:modal.trigger>
        </div>
    @endif
</div>
