@php($user = auth()->user())
<div class="-mx-4 -my-6 flex h-[calc(100dvh-3.5rem)] min-h-[30rem] sm:-mx-6 lg:-mx-8 lg:-my-8"
    wire:poll.{{ $conversation ? $pollSeconds : $sidebarPollSeconds }}s.visible
    data-ai-chat data-copy-label="{{ __('Copy') }}" data-copied-label="{{ __('Copied') }}" data-messages-workspace>

    {{-- Conversation sidebar: full width on small screens until a conversation is opened. --}}
    <aside @class(['w-full shrink-0 flex-col border-e border-zinc-200 bg-white lg:flex lg:w-80 dark:border-zinc-800 dark:bg-zinc-900', 'hidden' => $conversation, 'flex' => ! $conversation])
        aria-label="{{ __('Conversations') }}">
        @include('livewire.messages.partials.sidebar')
    </aside>

    <section @class(['min-w-0 flex-1 flex-col', 'flex' => $conversation, 'hidden lg:flex' => ! $conversation])>
        @if (! $conversation)
            <x-ui.empty-state icon="chat-bubble-left-right" class="m-auto" :heading="__('Select a conversation')"
                :description="__('Private messages with your mentor, mentees and project members, and the channels of your projects and cohort.')">
                <flux:modal.trigger name="msg-new">
                    <flux:button size="sm" variant="primary" icon="pencil-square">{{ __('New message') }}</flux:button>
                </flux:modal.trigger>
            </x-ui.empty-state>
        @else
            @include('livewire.messages.partials.thread')
        @endif
    </section>

    @include('livewire.messages.partials.modals')
</div>
