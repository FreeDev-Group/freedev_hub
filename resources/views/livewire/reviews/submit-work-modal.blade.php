<div>
    <flux:modal name="submit-work" class="w-full max-w-lg">
        @if ($work)
            <form wire:submit="submit" class="space-y-5">
                <div>
                    <flux:heading size="lg">{{ __('Submit for review') }}</flux:heading>
                    <flux:text class="mt-1">{{ $work->reviewTitle() }} · {{ $work->reviewContext() }}</flux:text>
                </div>

                <flux:textarea wire:model="note" :label="__('Summary')" :description="__('What did you do? Anything the reviewer should look at first?')" rows="3" />

                <flux:fieldset>
                    <flux:legend>{{ __('Evidence') }}</flux:legend>
                    <flux:description>{{ __('Add at least one link (pull request, demo, certificate…) or file.') }}</flux:description>

                    <div class="mt-3 space-y-2">
                        @foreach ($links as $i => $link)
                            <div class="flex gap-2" wire:key="link-{{ $i }}">
                                <flux:input wire:model="links.{{ $i }}" type="url" placeholder="https://github.com/…/pull/12" class="flex-1" :aria-label="__('Link :number', ['number' => $i + 1])" />
                                @if (count($links) > 1)
                                    <flux:button variant="ghost" icon="x-mark" wire:click="removeLink({{ $i }})" :aria-label="__('Remove')" />
                                @endif
                            </div>
                            <flux:error name="links.{{ $i }}" />
                        @endforeach
                        <flux:button size="sm" variant="ghost" icon="plus" wire:click="addLink">{{ __('Add link') }}</flux:button>
                    </div>

                    <div class="mt-4">
                        @if ($files)
                            <ul class="mb-2 space-y-1 text-sm">
                                @foreach ($files as $i => $file)
                                    <li class="flex items-center gap-2" wire:key="file-{{ $i }}">
                                        <flux:icon.paper-clip variant="micro" class="text-zinc-400" />
                                        <span class="flex-1 truncate">{{ $file->getClientOriginalName() }}</span>
                                        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeFile({{ $i }})" :aria-label="__('Remove')" />
                                    </li>
                                    <flux:error name="files.{{ $i }}" />
                                @endforeach
                            </ul>
                        @endif
                        @if (count($files) < $maxFiles)
                            <label class="inline-flex cursor-pointer items-center gap-2 rounded-lg border border-dashed border-zinc-300 px-3 py-2 text-sm text-zinc-600 hover:border-zinc-400 dark:border-zinc-600 dark:text-zinc-300">
                                <flux:icon.arrow-up-tray variant="micro" />
                                <span wire:loading.remove wire:target="files">{{ __('Attach files') }}</span>
                                <span wire:loading wire:target="files">{{ __('Uploading…') }}</span>
                                <input type="file" wire:model="files" multiple class="sr-only" accept=".{{ str_replace(',', ',.', $mimes) }}">
                            </label>
                        @endif
                        <flux:text size="sm" class="mt-1">{{ __('Up to :count files, 10 MB each.', ['count' => $maxFiles]) }}</flux:text>
                        <flux:error name="files" />
                    </div>
                    <flux:error name="evidence" />
                </flux:fieldset>

                <div class="flex justify-end gap-2">
                    <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
                    <flux:button variant="primary" type="submit" icon="paper-airplane">{{ __('Submit for review') }}</flux:button>
                </div>
            </form>
        @endif
    </flux:modal>
</div>
