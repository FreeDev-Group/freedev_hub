@php($conversation = $this->conversation)
<div class="-mx-4 -my-6 flex h-[calc(100dvh-3.5rem)] min-h-[28rem] sm:-mx-6 lg:-mx-8 lg:-my-8"
    data-ai-chat data-copy-label="{{ __('Copy') }}" data-copied-label="{{ __('Copied') }}">

    {{-- Conversation history (desktop) --}}
    <aside class="hidden w-72 shrink-0 border-e border-zinc-200 bg-white lg:block dark:border-zinc-800 dark:bg-zinc-900" aria-label="{{ __('Conversation history') }}">
        @include('livewire.ai.partials.conversations', ['prefix' => 'side', 'conversationId' => $conversationId])
    </aside>

    <section class="flex min-w-0 flex-1 flex-col">
        {{-- Header --}}
        <header class="flex h-12 shrink-0 items-center gap-2 border-b border-zinc-200 px-3 sm:px-4 dark:border-zinc-800">
            <flux:modal.trigger name="ai-history">
                <flux:button size="sm" variant="ghost" icon="bars-3-bottom-left" class="lg:hidden" :aria-label="__('Conversation history')" />
            </flux:modal.trigger>
            <flux:icon.sparkles variant="micro" class="shrink-0 text-accent-content" />
            <h1 class="min-w-0 flex-1 truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $conversation?->title ?? __('FreeDev AI') }}</h1>
            @if ($conversation)
                <flux:button size="sm" variant="ghost" icon="pencil-square" wire:click="startRename({{ $conversation->id }})" :aria-label="__('Rename')" class="max-sm:hidden" />
                <flux:button size="sm" variant="ghost" icon="plus" :href="route('ai.index')" wire:navigate class="lg:hidden" :aria-label="__('New conversation')" />
            @endif
        </header>

        {{-- Messages --}}
        <div class="min-h-0 flex-1 overflow-y-auto" x-data="aiChatScroll()" @if ($pending) wire:poll.1s @endif>
            @if ($messages->isEmpty())
                <div class="mx-auto flex max-w-3xl flex-col px-4 py-10 sm:py-16">
                    <div class="mb-8 text-center">
                        <div class="mx-auto mb-4 flex size-11 items-center justify-center rounded-xl border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900">
                            <flux:icon.sparkles class="size-5 text-accent-content" />
                        </div>
                        <flux:heading size="lg" level="2">{{ __('How can I help you learn today?') }}</flux:heading>
                        <flux:text class="mx-auto mt-2 max-w-md">{{ __('FreeDev AI explains concepts, reviews code and guides you through problems. It cannot see your projects or tasks unless you paste them here.') }}</flux:text>
                    </div>
                    <div class="grid gap-2 sm:grid-cols-2">
                        @foreach ($this->suggestions() as $index => $suggestion)
                            <button type="button" wire:click="suggest({{ $index }})" wire:key="suggestion-{{ $index }}"
                                class="flex items-start gap-3 rounded-lg border border-zinc-200 bg-white p-3 text-start text-sm transition hover:border-zinc-300 hover:bg-zinc-50 dark:border-zinc-800 dark:bg-zinc-900 dark:hover:border-zinc-700 dark:hover:bg-zinc-800/60">
                                <flux:icon :icon="$suggestion['icon']" variant="outline" class="mt-0.5 size-4 shrink-0 text-zinc-500 dark:text-zinc-400" />
                                <span class="min-w-0">
                                    <span class="block font-medium text-zinc-900 dark:text-white">{{ $suggestion['title'] }}</span>
                                    <span class="mt-0.5 line-clamp-2 block text-zinc-500 dark:text-zinc-400">{{ \Illuminate\Support\Str::before($suggestion['prompt'], "\n") }}</span>
                                </span>
                            </button>
                        @endforeach
                    </div>
                </div>
            @else
                <ol class="mx-auto max-w-3xl space-y-6 px-4 py-6" aria-live="polite" aria-label="{{ __('Messages') }}">
                    @foreach ($messages as $message)
                        @if (! $message->isAssistant())
                            <li class="flex justify-end" wire:key="msg-{{ $message->id }}">
                                <div class="max-w-[85%] whitespace-pre-wrap break-words rounded-2xl rounded-ee-md bg-zinc-100 px-4 py-2.5 text-sm text-zinc-900 dark:bg-zinc-800 dark:text-zinc-100">{{ $message->content }}</div>
                            </li>
                        @else
                            @php($status = $message->status)
                            <li class="flex gap-3" wire:key="msg-{{ $message->id }}-{{ $status->value }}">
                                <div class="mt-0.5 flex size-7 shrink-0 items-center justify-center rounded-lg border border-zinc-200 bg-white dark:border-zinc-700 dark:bg-zinc-900" aria-hidden="true">
                                    <flux:icon.sparkles variant="micro" class="text-accent-content" />
                                </div>
                                <div class="min-w-0 flex-1" x-data="{ copied: false }">
                                    <span class="sr-only">{{ __('FreeDev AI') }}:</span>

                                    @if ($status === \App\Enums\AiMessageStatus::Queued)
                                        <div class="flex items-center gap-2 py-1 text-sm text-zinc-500 dark:text-zinc-400" role="status">
                                            <flux:icon.clock variant="micro" />
                                            @if ($queuePosition)
                                                {{ trans_choice('Waiting in queue — :count request ahead|Waiting in queue — :count requests ahead', $queuePosition, ['count' => $queuePosition]) }}
                                            @else
                                                {{ __('Waiting for the assistant…') }}
                                            @endif
                                        </div>
                                    @elseif ($status === \App\Enums\AiMessageStatus::Generating && trim($message->content) === '')
                                        <div class="flex items-center gap-2 py-1 text-sm text-zinc-500 dark:text-zinc-400" role="status">
                                            <span class="ai-typing" aria-hidden="true"><span></span><span></span><span></span></span>
                                            {{ __('Thinking…') }}
                                        </div>
                                    @endif

                                    @if (trim($message->visibleContent()) !== '')
                                        @if ($status === \App\Enums\AiMessageStatus::Generating)
                                            <div class="ai-markdown ai-streaming">{!! \App\Support\Markdown::toHtml($message->visibleContent()) !!}</div>
                                        @else
                                            <div class="ai-markdown" wire:ignore x-data="aiMarkdown()">{!! \App\Support\Markdown::toHtml($message->visibleContent()) !!}</div>
                                        @endif
                                        <textarea class="hidden" x-ref="raw" aria-hidden="true" tabindex="-1">{{ $message->visibleContent() }}</textarea>
                                    @endif

                                    @if ($status === \App\Enums\AiMessageStatus::Failed)
                                        <div class="mt-2 flex items-start gap-2 rounded-lg border border-red-200 bg-red-50 px-3 py-2 text-sm text-red-700 dark:border-red-900/60 dark:bg-red-950/40 dark:text-red-300" role="alert">
                                            <flux:icon.exclamation-triangle variant="micro" class="mt-0.5 shrink-0" />
                                            <span>{{ \App\Services\AI\AIProviderException::describe($message->error_code) }}</span>
                                        </div>
                                    @elseif ($status === \App\Enums\AiMessageStatus::Cancelled)
                                        <flux:text size="sm" class="mt-2 italic">{{ __('Generation stopped.') }}</flux:text>
                                    @elseif ($status === \App\Enums\AiMessageStatus::Completed && $message->finish_reason === 'length')
                                        <flux:text size="sm" class="mt-2">{{ __('The answer reached the length limit. Ask “continue” for more.') }}</flux:text>
                                    @endif

                                    <div class="mt-2 flex flex-wrap items-center gap-1 text-xs text-zinc-500 dark:text-zinc-400">
                                        @if ($status->isPending())
                                            <flux:button size="xs" variant="ghost" icon="stop" wire:click="stop({{ $message->id }})">{{ __('Stop') }}</flux:button>
                                        @else
                                            @if (trim($message->visibleContent()) !== '')
                                                <flux:button size="xs" variant="ghost" icon="clipboard-document"
                                                    x-on:click="window.aiCopy($refs.raw.value).then(() => { copied = true; setTimeout(() => copied = false, 1500) })">
                                                    <span x-text="copied ? @js(__('Copied')) : @js(__('Copy'))">{{ __('Copy') }}</span>
                                                </flux:button>
                                            @endif
                                            @if ($status->canRetry() && $message->id === $lastMessageId)
                                                <flux:button size="xs" variant="ghost" icon="arrow-path" wire:click="retry({{ $message->id }})">{{ __('Retry') }}</flux:button>
                                            @endif
                                            @if ($status === \App\Enums\AiMessageStatus::Completed)
                                                <span class="px-1">{{ $message->model }}@if ($message->duration_ms) · {{ number_format($message->duration_ms / 1000, 1) }} s @endif</span>
                                            @endif
                                        @endif
                                    </div>
                                </div>
                            </li>
                        @endif
                    @endforeach
                </ol>
            @endif
        </div>

        {{-- Composer --}}
        <div class="shrink-0 border-t border-zinc-200 bg-zinc-50/80 px-3 pb-3 pt-2 sm:px-4 dark:border-zinc-800 dark:bg-zinc-950/80">
            <form wire:submit="send" class="mx-auto max-w-3xl">
                <div class="rounded-xl border border-zinc-200 bg-white shadow-xs focus-within:border-accent dark:border-zinc-700 dark:bg-zinc-900">
                    <label for="ai-prompt" class="sr-only">{{ __('Message FreeDev AI') }}</label>
                    <textarea id="ai-prompt" wire:model="prompt" rows="1" maxlength="{{ $maxCharacters }}"
                        x-data="aiComposer()" x-on:keydown.enter="submit($event)"
                        placeholder="{{ __('Ask a question about code, a concept or a task…') }}"
                        class="block max-h-60 w-full resize-none border-0 bg-transparent px-4 pt-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-0 dark:text-white"
                        @disabled($pending !== null)></textarea>
                    <div class="flex items-center gap-2 px-2 pb-2">
                        @if (count($models) > 1)
                            <label for="ai-model" class="sr-only">{{ __('Model') }}</label>
                            <select id="ai-model" wire:model="model" class="h-8 max-w-[11rem] truncate rounded-md border-0 bg-transparent px-2 text-xs text-zinc-600 hover:bg-zinc-100 focus:ring-2 focus:ring-accent dark:text-zinc-300 dark:hover:bg-zinc-800">
                                @foreach ($models as $option)
                                    <option value="{{ $option }}">{{ $option }}</option>
                                @endforeach
                            </select>
                        @else
                            <span class="px-2 text-xs text-zinc-500 dark:text-zinc-400">{{ $models[0] }}</span>
                        @endif
                        <div class="flex-1"></div>
                        @if ($pending)
                            <flux:button size="sm" icon="stop" wire:click="stop({{ $pending->id }})">{{ __('Stop') }}</flux:button>
                        @else
                            <flux:button type="submit" size="sm" variant="primary" icon="paper-airplane" :aria-label="__('Send')">
                                <span class="max-sm:sr-only">{{ __('Send') }}</span>
                            </flux:button>
                        @endif
                    </div>
                </div>
                <flux:error name="prompt" class="mt-2" />
                <p class="mt-2 flex flex-wrap justify-between gap-x-4 gap-y-1 text-xs text-zinc-500 dark:text-zinc-400">
                    <span>{{ __('AI answers can be wrong: check them before relying on them. Never paste passwords or secrets.') }}</span>
                    @if ($remaining !== null)
                        <span>{{ trans_choice(':count request left today|:count requests left today', $remaining, ['count' => $remaining]) }}</span>
                    @endif
                </p>
            </form>
        </div>
    </section>

    {{-- Mobile history --}}
    <flux:modal name="ai-history" flyout position="left" class="w-80 !p-0 lg:hidden">
        <div class="h-dvh pt-10">
            @include('livewire.ai.partials.conversations', ['prefix' => 'mobile', 'conversationId' => $conversationId])
        </div>
    </flux:modal>

    <flux:modal name="ai-rename" class="w-full max-w-md">
        <form wire:submit="rename" class="space-y-6">
            <flux:heading size="lg">{{ __('Rename conversation') }}</flux:heading>
            <flux:input wire:model="title" :label="__('Title')" maxlength="120" required />
            <div class="flex justify-end gap-2">
                <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
            </div>
        </form>
    </flux:modal>

    <x-ui.confirm-dialog name="ai-delete" :heading="__('Delete this conversation?')" :description="__('The conversation and its messages are permanently deleted.')">
        <flux:button variant="danger" wire:click="delete">{{ __('Delete') }}</flux:button>
    </x-ui.confirm-dialog>

    <x-ui.confirm-dialog name="ai-delete-all" :heading="__('Delete all conversations?')" :description="__('Every FreeDev AI conversation of your account is permanently deleted.')">
        <flux:button variant="danger" wire:click="deleteAll">{{ __('Delete all') }}</flux:button>
    </x-ui.confirm-dialog>
</div>
