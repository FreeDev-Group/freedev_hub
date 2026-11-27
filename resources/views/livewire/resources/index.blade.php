<div>
    <x-ui.page-header :heading="__('Resource Center')" :description="__('Tools, documentation, starter kits and opportunities curated for the community.')" />

    <div class="mb-6 flex flex-col gap-2 sm:flex-row sm:items-center">
        <flux:input wire:model.live.debounce.300ms="search" icon="magnifying-glass" :placeholder="__('Search resources')" class="sm:max-w-xs" :aria-label="__('Search')" clearable />
        <flux:select wire:model.live="category" class="sm:max-w-60" :aria-label="__('Category')">
            <flux:select.option value="">{{ __('All categories') }}</flux:select.option>
            @foreach ($categories as $option)
                <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
            @endforeach
        </flux:select>
    </div>

    @if ($groups->isEmpty())
        <x-ui.panel :padded="false">
            <x-ui.empty-state icon="book-open" :heading="$filtered ? __('No matching resources') : __('No resources yet')" :description="$filtered ? __('Try a different search or category.') : __('Resources shared with you will appear here.')" />
        </x-ui.panel>
    @else
        <div class="space-y-8" wire:loading.class="opacity-60">
            @foreach ($groups as $items)
                @php($cat = $items->first()->category)
                <section aria-labelledby="cat-{{ $cat->id }}">
                    <h2 id="cat-{{ $cat->id }}" class="mb-3 flex items-center gap-2 text-sm font-semibold text-zinc-700 dark:text-zinc-200">
                        <flux:icon :icon="$cat->icon" variant="mini" class="text-zinc-400" />{{ $cat->name }}
                    </h2>
                    <div class="grid gap-4 sm:grid-cols-2 xl:grid-cols-3">
                        @foreach ($items as $resource)
                            <article wire:key="res-{{ $resource->id }}" class="flex flex-col rounded-xl border border-zinc-200 bg-white p-4 dark:border-zinc-800 dark:bg-zinc-900">
                                <div class="flex items-start gap-3">
                                    <span class="flex size-9 shrink-0 items-center justify-center rounded-lg bg-zinc-100 dark:bg-zinc-800">
                                        <flux:icon :icon="$resource->icon ?: ($resource->hasFile() ? 'document-arrow-down' : 'link')" variant="mini" class="text-accent" />
                                    </span>
                                    <div class="min-w-0">
                                        <h3 class="font-medium text-zinc-900 dark:text-white">{{ $resource->title }}</h3>
                                        @if ($resource->description)
                                            <p class="mt-1 line-clamp-3 text-sm text-zinc-600 dark:text-zinc-400">{{ $resource->description }}</p>
                                        @endif
                                    </div>
                                </div>
                                @if ($resource->access_instructions)
                                    <p class="mt-3 rounded-lg bg-zinc-50 px-3 py-2 text-xs text-zinc-600 dark:bg-zinc-800/60 dark:text-zinc-300">{{ $resource->access_instructions }}</p>
                                @endif
                                <div class="mt-auto flex flex-wrap gap-2 pt-4">
                                    @if ($resource->url)
                                        <flux:button size="sm" icon-trailing="arrow-top-right-on-square" :href="$resource->url" target="_blank" rel="noopener noreferrer">{{ __('Open') }}</flux:button>
                                    @endif
                                    @if ($resource->hasFile())
                                        <flux:button size="sm" variant="ghost" icon="arrow-down-tray" :href="route('resources.file', $resource)">{{ __('Download') }}</flux:button>
                                    @endif
                                </div>
                            </article>
                        @endforeach
                    </div>
                </section>
            @endforeach
        </div>
    @endif
</div>
