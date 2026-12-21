@php
    $mine = $message->user_id === $user->id;
    $chip = $message->subject_type ? $subjects->present($user, $message) : null;
    $reactions = $message->reactions->groupBy('emoji');
    // Same rules as MessagePolicy, evaluated once per render (actions re-check the policy).
    $canEdit = $mine && $canPost && ($editWindow === 0 || $message->created_at->gt(now()->subMinutes($editWindow)));
    $canDelete = $mine || ($canManage && $conversation->type->isChannel());
    $canReport = ! $mine;
@endphp
<li id="message-{{ $message->id }}" wire:key="msg-{{ $message->id }}-{{ $message->edited_at?->getTimestamp() }}-{{ $message->deleted_at ? 'd' : 'v' }}"
    @class(['group relative flex gap-3 rounded-lg px-2 py-1.5 hover:bg-zinc-50 dark:hover:bg-zinc-900/60', 'msg-focus' => $focusMessage === $message->id])>
    <flux:avatar size="sm" class="mt-0.5 shrink-0" :name="$message->author?->name ?? '?'" :initials="$message->author?->initials() ?? '?'" />
    <div class="min-w-0 flex-1">
        <div class="flex flex-wrap items-baseline gap-x-2">
            <span class="text-sm font-semibold text-zinc-900 dark:text-white">{{ $message->author?->name ?? __('Former user') }}</span>
            <time class="text-[11px] text-zinc-400" datetime="{{ $message->created_at->toIso8601String() }}" title="{{ $message->created_at->isoFormat('LLLL') }}">
                {{ $message->created_at->isToday() ? $message->created_at->format('H:i') : $message->created_at->isoFormat('lll') }}
            </time>
            @if ($message->edited_at && ! $message->deleted_at)
                @if ($message->revisions_count)
                    <button type="button" wire:click="showHistory({{ $message->id }})" class="text-[11px] text-zinc-400 underline-offset-2 hover:underline">{{ __('(edited)') }}</button>
                @else
                    <span class="text-[11px] text-zinc-400">{{ __('(edited)') }}</span>
                @endif
            @endif
            @if ($message->pinned_at)
                <span class="inline-flex items-center gap-0.5 text-[11px] text-amber-600 dark:text-amber-400"><flux:icon.bookmark variant="micro" class="size-3" />{{ __('Pinned') }}</span>
            @endif
        </div>

        @if ($message->deleted_at)
            <p class="text-sm italic text-zinc-400">{{ __('This message was deleted.') }}</p>
        @else
            @if ($message->parent)
                <a href="#message-{{ $message->parent->id }}" class="mb-1 mt-0.5 block border-s-2 border-zinc-300 ps-2 text-xs text-zinc-500 hover:text-zinc-700 dark:border-zinc-600 dark:text-zinc-400 dark:hover:text-zinc-200">
                    <span class="font-medium">{{ $message->parent->author?->name ?? __('Former user') }}</span>:
                    {{ $message->parent->deleted_at ? __('This message was deleted.') : \Illuminate\Support\Str::limit($message->parent->body, 120) }}
                </a>
            @endif

            @if ($editingId === $message->id)
                <form wire:submit="saveEdit" class="mt-1 space-y-2">
                    <flux:textarea wire:model="editBody" rows="3" maxlength="{{ $maxLength }}" :aria-label="__('Edit message')" x-init="$el.focus()" x-on:keydown.escape="$wire.cancelEdit()" />
                    <flux:error name="body" />
                    <div class="flex gap-2">
                        <flux:button size="xs" type="submit" variant="primary">{{ __('Save') }}</flux:button>
                        <flux:button size="xs" variant="ghost" wire:click="cancelEdit">{{ __('Cancel') }}</flux:button>
                    </div>
                </form>
            @elseif ($message->html !== '')
                <div class="ai-markdown msg-body text-sm" wire:ignore x-data="aiMarkdown()">{!! $message->html !!}</div>
            @endif

            @if ($chip)
                <a href="{{ $chip['url'] }}" wire:navigate class="mt-1.5 inline-flex max-w-full items-center gap-2 rounded-md border border-zinc-200 bg-white px-2 py-1 text-xs hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900 dark:hover:border-zinc-600">
                    <flux:icon :icon="$chip['icon']" variant="micro" class="shrink-0 text-zinc-500" />
                    <span class="text-zinc-500 dark:text-zinc-400">{{ $chip['label'] }}</span>
                    <span class="truncate font-medium text-zinc-900 dark:text-white">{{ $chip['title'] }}</span>
                </a>
            @elseif ($message->subject_type)
                <span class="mt-1.5 inline-flex items-center gap-1.5 rounded-md border border-dashed border-zinc-300 px-2 py-1 text-xs text-zinc-500 dark:border-zinc-700">
                    <flux:icon.lock-closed variant="micro" class="size-3" />{{ __('Shared record you cannot access') }}
                </span>
            @endif

            @foreach ($message->references ?? [] as $ref)
                <a href="{{ $ref['url'] }}" target="_blank" rel="noopener noreferrer nofollow" class="me-1 mt-1.5 inline-flex items-center gap-1.5 rounded-md border border-zinc-200 px-2 py-0.5 text-xs text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300">
                    <flux:icon :icon="$ref['type'] === 'github_pull' ? 'arrows-right-left' : 'exclamation-circle'" variant="micro" class="size-3" />
                    {{ $ref['type'] === 'github_pull' ? __('Pull request') : __('Issue') }} {{ $ref['repository'] }}#{{ $ref['number'] }}
                </a>
            @endforeach

            @if ($message->attachments->isNotEmpty())
                <div class="mt-2 flex flex-wrap gap-2">
                    @foreach ($message->attachments as $file)
                        @if ($file->isImage())
                            <a href="{{ route('message-attachments.show', $file) }}" class="block overflow-hidden rounded-md border border-zinc-200 dark:border-zinc-700" title="{{ $file->original_name }}">
                                <img src="{{ route('message-attachments.show', ['attachment' => $file, 'inline' => 1]) }}" alt="{{ $file->original_name }}" loading="lazy" class="max-h-48 max-w-64 object-cover">
                            </a>
                        @else
                            <a href="{{ route('message-attachments.show', $file) }}" class="inline-flex max-w-64 items-center gap-2 rounded-md border border-zinc-200 bg-white px-2.5 py-1.5 text-xs hover:border-zinc-300 dark:border-zinc-700 dark:bg-zinc-900">
                                <flux:icon.paper-clip variant="micro" class="shrink-0 text-zinc-500" />
                                <span class="truncate font-medium text-zinc-800 dark:text-zinc-200">{{ $file->original_name }}</span>
                                <span class="shrink-0 text-zinc-400">{{ number_format($file->size / 1024, 0) }} KB</span>
                            </a>
                        @endif
                    @endforeach
                </div>
            @endif

            @if ($reactions->isNotEmpty())
                <div class="mt-1.5 flex flex-wrap gap-1">
                    @foreach ($reactions as $emoji => $group)
                        @php($reacted = $group->contains('user_id', $user->id))
                        <button type="button" wire:click="react({{ $message->id }}, @js($emoji))" @disabled(! $canPost)
                            title="{{ $group->map(fn ($r) => $r->user?->name)->filter()->implode(', ') }}"
                            aria-pressed="{{ $reacted ? 'true' : 'false' }}"
                            @class(['inline-flex items-center gap-1 rounded-full border px-1.5 py-0.5 text-xs', 'border-accent bg-accent/10 text-zinc-900 dark:text-white' => $reacted, 'border-zinc-200 text-zinc-600 hover:border-zinc-300 dark:border-zinc-700 dark:text-zinc-300' => ! $reacted])>
                            <span>{{ $emoji }}</span><span>{{ $group->count() }}</span>
                        </button>
                    @endforeach
                </div>
            @endif
        @endif

        @if ($myLastId === $message->id && $seenBy > 0)
            <p class="mt-0.5 text-[11px] text-zinc-400">{{ $conversation->isDirect() ? __('Seen') : trans_choice('Seen by :count person|Seen by :count people', $seenBy, ['count' => $seenBy]) }}</p>
        @endif
    </div>

    @if (! $message->deleted_at && $editingId !== $message->id)
        <div class="absolute -top-3 end-2 hidden items-center gap-0.5 rounded-md border border-zinc-200 bg-white p-0.5 shadow-xs group-focus-within:flex group-hover:flex dark:border-zinc-700 dark:bg-zinc-900">
            @if ($canPost)
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="xs" variant="ghost" square icon="face-smile" :aria-label="__('Add reaction')" />
                    <flux:menu class="!p-1">
                        <div class="flex gap-0.5">
                            @foreach ($emojis as $emoji)
                                <button type="button" class="rounded p-1 text-base hover:bg-zinc-100 dark:hover:bg-zinc-800" wire:click="react({{ $message->id }}, @js($emoji))" aria-label="{{ __('React with :emoji', ['emoji' => $emoji]) }}">{{ $emoji }}</button>
                            @endforeach
                        </div>
                    </flux:menu>
                </flux:dropdown>
                <flux:button size="xs" variant="ghost" square icon="arrow-uturn-left" wire:click="startReply({{ $message->id }})" :aria-label="__('Reply')" />
            @endif
            <flux:dropdown position="bottom" align="end">
                <flux:button size="xs" variant="ghost" square icon="ellipsis-horizontal" :aria-label="__('Message actions')" />
                <flux:menu>
                    @if ($canEdit)
                        <flux:menu.item icon="pencil-square" wire:click="startEdit({{ $message->id }})">{{ __('Edit') }}</flux:menu.item>
                    @endif
                    @if ($canManage)
                        <flux:menu.item icon="bookmark" wire:click="pin({{ $message->id }})">{{ $message->pinned_at ? __('Unpin') : __('Pin') }}</flux:menu.item>
                    @endif
                    <flux:menu.item icon="link" x-on:click="window.aiCopy('{{ route('messages.index', ['conversation' => $conversation->id, 'message' => $message->id]) }}')">{{ __('Copy link') }}</flux:menu.item>
                    @if ($canReport)
                        <flux:menu.item icon="flag" wire:click="startReport({{ $message->id }})">{{ __('Report') }}</flux:menu.item>
                    @endif
                    @if ($canDelete)
                        <flux:menu.separator />
                        <flux:menu.item icon="trash" variant="danger" wire:click="confirmDelete({{ $message->id }})">{{ __('Delete') }}</flux:menu.item>
                    @endif
                </flux:menu>
            </flux:dropdown>
        </div>
    @endif
</li>
