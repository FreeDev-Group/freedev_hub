<div class="shrink-0 border-t border-zinc-200 bg-zinc-50/80 px-3 pb-3 pt-2 sm:px-4 dark:border-zinc-800 dark:bg-zinc-950/80">
    <form wire:submit="send" class="mx-auto max-w-3xl">
        @if ($replyingTo)
            <div class="mb-2 flex items-start gap-2 rounded-md border-s-2 border-accent bg-white px-3 py-1.5 text-xs text-zinc-600 dark:bg-zinc-900 dark:text-zinc-300">
                <flux:icon.arrow-uturn-left variant="micro" class="mt-0.5 shrink-0" />
                <span class="min-w-0 flex-1 truncate">{{ __('Replying to :name', ['name' => $replyingTo->author?->name ?? __('Former user')]) }}: {{ \Illuminate\Support\Str::limit($replyingTo->body, 100) }}</span>
                <button type="button" wire:click="cancelReply" aria-label="{{ __('Cancel reply') }}"><flux:icon.x-mark variant="micro" /></button>
            </div>
        @endif

        <div class="rounded-xl border border-zinc-200 bg-white shadow-xs focus-within:border-accent dark:border-zinc-700 dark:bg-zinc-900">
            @if ($referenceChip || $uploads)
                <div class="flex flex-wrap gap-1.5 px-3 pt-2">
                    @if ($referenceChip)
                        <span class="inline-flex max-w-full items-center gap-1.5 rounded-md bg-zinc-100 px-2 py-1 text-xs dark:bg-zinc-800">
                            <flux:icon :icon="$referenceChip['icon']" variant="micro" class="size-3 shrink-0" />
                            <span class="truncate">{{ $referenceChip['label'] }}: {{ $referenceChip['title'] }}</span>
                            <button type="button" wire:click="clearReference" aria-label="{{ __('Remove reference') }}"><flux:icon.x-mark variant="micro" class="size-3" /></button>
                        </span>
                    @endif
                    @foreach ($uploads as $index => $upload)
                        <span class="inline-flex max-w-56 items-center gap-1.5 rounded-md bg-zinc-100 px-2 py-1 text-xs dark:bg-zinc-800" wire:key="upload-{{ $index }}">
                            <flux:icon.paper-clip variant="micro" class="size-3 shrink-0" />
                            <span class="truncate">{{ $upload->getClientOriginalName() }}</span>
                            <button type="button" wire:click="removeUpload({{ $index }})" aria-label="{{ __('Remove file') }}"><flux:icon.x-mark variant="micro" class="size-3" /></button>
                        </span>
                    @endforeach
                </div>
            @endif

            <label for="msg-composer" class="sr-only">{{ __('Write a message') }}</label>
            <textarea id="msg-composer" wire:model="body" rows="1" maxlength="{{ $maxLength }}"
                x-data="aiComposer()" x-on:keydown.enter="submit($event)" x-on:input.throttle.3000ms="$wire.typing()"
                placeholder="{{ __('Message :name — Markdown, `code` and @username supported', ['name' => $conversation->title($user)]) }}"
                class="block max-h-60 w-full resize-none border-0 bg-transparent px-4 pt-3 text-sm text-zinc-900 placeholder:text-zinc-400 focus:outline-none focus:ring-0 dark:text-white"></textarea>

            <div class="flex items-center gap-1 px-2 pb-2">
                @if ($maxFiles > 0)
                    <label class="inline-flex size-8 cursor-pointer items-center justify-center rounded-md text-zinc-500 hover:bg-zinc-100 hover:text-zinc-800 dark:hover:bg-zinc-800 dark:hover:text-zinc-200" title="{{ __('Attach files (max :count, :size MB each)', ['count' => $maxFiles, 'size' => round($maxKb / 1024, 1)]) }}">
                        <flux:icon.paper-clip variant="outline" class="size-4" />
                        <span class="sr-only">{{ __('Attach files') }}</span>
                        <input type="file" class="sr-only" wire:model="uploads" multiple>
                    </label>
                @endif
                @if ($shareables)
                    <flux:dropdown position="top" align="start">
                        <flux:button size="sm" variant="ghost" square icon="link" :aria-label="__('Reference a record')" />
                        <flux:menu class="max-h-80 min-w-64 overflow-y-auto">
                            @foreach ($shareables as $group => $items)
                                <flux:menu.heading>{{ $group }}</flux:menu.heading>
                                @foreach ($items as $item)
                                    <flux:menu.item wire:click="$set('reference', '{{ $item['key'] }}')" wire:key="share-{{ $item['key'] }}">{{ \Illuminate\Support\Str::limit($item['title'], 50) }}</flux:menu.item>
                                @endforeach
                            @endforeach
                        </flux:menu>
                    </flux:dropdown>
                @endif
                <div wire:loading wire:target="uploads" class="text-xs text-zinc-500">{{ __('Uploading…') }}</div>
                <div class="flex-1"></div>
                <flux:button type="submit" size="sm" variant="primary" icon="paper-airplane" wire:loading.attr="disabled" wire:target="send,uploads" :aria-label="__('Send')">
                    <span class="max-sm:sr-only">{{ __('Send') }}</span>
                </flux:button>
            </div>
        </div>
        <flux:error name="body" class="mt-2" />
        <flux:error name="files" class="mt-2" />
        @foreach ($errors->get('files.*') as $messages)
            <flux:error :message="$messages[0]" class="mt-2" />
        @endforeach
        <flux:error name="uploads.*" class="mt-2" />
        <flux:error name="reference" class="mt-2" />
    </form>
</div>
