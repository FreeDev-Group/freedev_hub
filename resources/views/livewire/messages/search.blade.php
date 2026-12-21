@php($user = auth()->user())
<div>
    <x-ui.page-header :heading="__('Search messages')" :description="__('Searches your own conversations and channels only.')"
        :breadcrumbs="[__('Messages') => route('messages.index'), __('Search') => null]" />

    <x-ui.panel :padded="false">
        <x-ui.toolbar>
            <flux:input wire:model.live.debounce.400ms="term" icon="magnifying-glass" :placeholder="__('Words in the message')" class="sm:max-w-xs" :aria-label="__('Search text')" clearable />
            <flux:input wire:model.live.debounce.400ms="sender" icon="user" :placeholder="__('Sender name or @username')" class="sm:max-w-52" :aria-label="__('Sender')" />
            <flux:select wire:model.live="conversation" class="sm:max-w-60" :aria-label="__('Conversation or channel')">
                <flux:select.option value="">{{ __('All conversations') }}</flux:select.option>
                @foreach ($conversations as $option)
                    <flux:select.option :value="$option->id">{{ $option->title($user) }}@if (! $option->isDirect() && $option->scopeLabel()) · {{ $option->scopeLabel() }}@endif</flux:select.option>
                @endforeach
            </flux:select>
            <flux:input type="date" wire:model.live="from" class="sm:max-w-40" :aria-label="__('From')" />
            <flux:input type="date" wire:model.live="to" class="sm:max-w-40" :aria-label="__('To')" />
            @if ($filtered)<flux:button variant="ghost" size="sm" wire:click="clearFilters">{{ __('Clear filters') }}</flux:button>@endif
        </x-ui.toolbar>

        @if (! $filtered)
            <x-ui.empty-state icon="magnifying-glass" :heading="__('Search your messages')" :description="__('Type at least two characters, or filter by sender, conversation or date.')" />
        @elseif ($results->isEmpty())
            <x-ui.empty-state icon="magnifying-glass" :heading="__('No messages found')" :description="__('Try other words or remove a filter.')" />
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($results as $result)
                    <li wire:key="result-{{ $result->id }}">
                        <a href="{{ route('messages.index', ['conversation' => $result->conversation_id, 'message' => $result->id]) }}" wire:navigate class="block px-5 py-3 hover:bg-zinc-50 dark:hover:bg-zinc-800/50">
                            <div class="flex flex-wrap items-baseline gap-x-2 text-xs text-zinc-500 dark:text-zinc-400">
                                <span class="font-medium text-zinc-900 dark:text-white">{{ $result->author?->name ?? __('Former user') }}</span>
                                <span>{{ $result->conversation->title($user) }}@if (! $result->conversation->isDirect() && $result->conversation->scopeLabel()) · {{ $result->conversation->scopeLabel() }}@endif</span>
                                <time datetime="{{ $result->created_at->toIso8601String() }}">{{ $result->created_at->isoFormat('lll') }}</time>
                            </div>
                            <p class="mt-1 line-clamp-2 text-sm text-zinc-700 dark:text-zinc-300">{{ \Illuminate\Support\Str::limit($result->body, 240) }}</p>
                        </a>
                    </li>
                @endforeach
            </ul>
            <x-ui.pagination :paginator="$results" />
        @endif
    </x-ui.panel>
</div>
