{{--
    Command palette. Opened with Ctrl/Cmd+K or the top bar search button.
    Arrow keys move, Enter opens, Esc closes. Recent searches and visited
    results are kept in this browser only (localStorage).
--}}
<div
    x-data="{
        active: 0,
        recent: [],
        terms: [],
        init() {
            try {
                this.recent = JSON.parse(localStorage.getItem('fdh.search.recent') || '[]');
                this.terms = JSON.parse(localStorage.getItem('fdh.search.terms') || '[]');
            } catch (e) { this.recent = []; this.terms = []; }
        },
        options() { return [...this.$refs.list.querySelectorAll('[data-result]')]; },
        move(step) {
            const count = this.options().length;
            if (! count) return;
            this.active = (this.active + step + count) % count;
            this.options()[this.active]?.scrollIntoView({ block: 'nearest' });
        },
        choose() { this.options()[this.active]?.click(); },
        remember(item) {
            const term = $wire.query.trim();
            try {
                this.recent = [item, ...this.recent.filter(r => r.url !== item.url)].slice(0, 5);
                localStorage.setItem('fdh.search.recent', JSON.stringify(this.recent));
                if (term.length >= 2) {
                    this.terms = [term, ...this.terms.filter(t => t !== term)].slice(0, 5);
                    localStorage.setItem('fdh.search.terms', JSON.stringify(this.terms));
                }
            } catch (e) {}
            $flux.modal('command-palette').close();
        },
        clearRecent() {
            this.recent = []; this.terms = [];
            try { localStorage.removeItem('fdh.search.recent'); localStorage.removeItem('fdh.search.terms'); } catch (e) {}
        },
    }"
    x-on:keydown.window.ctrl.k.prevent="$flux.modal('command-palette').show()"
    x-on:keydown.window.meta.k.prevent="$flux.modal('command-palette').show()"
>
    <flux:modal name="command-palette" class="w-full max-w-xl !p-0" :closable="false">
        <div class="flex items-center gap-2 border-b border-zinc-200 px-4 dark:border-zinc-700">
            <flux:icon.magnifying-glass variant="mini" class="shrink-0 text-zinc-400" wire:loading.remove wire:target="query" />
            <flux:icon.loading variant="mini" class="shrink-0 text-zinc-400" wire:loading wire:target="query" />
            <input
                type="text"
                wire:model.live.debounce.250ms="query"
                x-on:input="active = 0"
                x-on:keydown.down.prevent="move(1)"
                x-on:keydown.up.prevent="move(-1)"
                x-on:keydown.enter.prevent="choose()"
                autofocus
                autocomplete="off"
                spellcheck="false"
                role="combobox"
                aria-expanded="true"
                aria-controls="global-search-results"
                x-bind:aria-activedescendant="'search-option-' + active"
                aria-label="{{ __('Search') }}"
                placeholder="{{ __('Search people, projects, tasks, training… or type a command') }}"
                class="h-12 w-full border-0 bg-transparent text-sm text-zinc-900 placeholder-zinc-400 outline-none focus:outline-none focus-visible:outline-none dark:text-white"
            />
            <kbd class="hidden rounded border border-zinc-200 px-1.5 py-0.5 text-[10px] text-zinc-500 sm:inline dark:border-zinc-700">Esc</kbd>
        </div>

        <div x-ref="list" id="global-search-results" role="listbox" aria-label="{{ __('Results') }}" class="max-h-[min(28rem,60vh)] overflow-y-auto p-2">
            @if ($term === '')
                <template x-if="terms.length || recent.length">
                    <div class="mb-2">
                        <div class="flex items-center justify-between px-2 py-1.5">
                            <span class="text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ __('Recent') }}</span>
                            <button type="button" class="text-xs text-zinc-400 hover:text-zinc-700 dark:hover:text-zinc-200" x-on:click="clearRecent()">{{ __('Clear') }}</button>
                        </div>
                        <div class="flex flex-wrap gap-1.5 px-2 pb-1.5" x-show="terms.length">
                            <template x-for="term in terms" :key="term">
                                <button type="button" class="rounded-md border border-zinc-200 px-2 py-0.5 text-xs text-zinc-600 hover:bg-zinc-100 dark:border-zinc-700 dark:text-zinc-300 dark:hover:bg-zinc-800" x-text="term" x-on:click="$wire.set('query', term)"></button>
                            </template>
                        </div>
                        <template x-for="item in recent" :key="item.url">
                            <a x-bind:href="item.url" wire:navigate x-on:click="remember(item)" class="flex items-center gap-3 rounded-md px-2 py-2 text-sm text-zinc-700 hover:bg-zinc-100 dark:text-zinc-300 dark:hover:bg-zinc-800">
                                <flux:icon.clock variant="micro" class="text-zinc-400" />
                                <span class="truncate" x-text="item.title"></span>
                            </a>
                        </template>
                    </div>
                </template>
            @endif

            @if ($tooShort)
                <p class="px-3 py-6 text-center text-sm text-zinc-500">{{ __('Type at least :count characters.', ['count' => \App\Services\Search\GlobalSearch::MIN_LENGTH]) }}</p>
            @elseif ($groups === [] && $term !== '')
                <div class="px-3 py-8 text-center" wire:loading.remove wire:target="query">
                    <p class="text-sm font-medium text-zinc-900 dark:text-white">{{ __('No results for “:term”', ['term' => $term]) }}</p>
                    <p class="mt-1 text-xs text-zinc-500">{{ __('Results only include records you have access to.') }}</p>
                </div>
            @endif

            @php($index = 0)
            @foreach ($groups as $group)
                <div class="mb-1" wire:key="group-{{ $group['key'] }}" role="group" aria-label="{{ $group['label'] }}">
                    <div class="px-2 py-1.5 text-xs font-medium text-zinc-500 dark:text-zinc-400">{{ $group['label'] }}</div>
                    @foreach ($group['items'] as $item)
                        <a href="{{ $item['url'] }}"
                           wire:navigate
                           data-result
                           id="search-option-{{ $index }}"
                           role="option"
                           x-bind:aria-selected="active === {{ $index }}"
                           x-bind:class="active === {{ $index }} && 'bg-zinc-100 dark:bg-zinc-800'"
                           x-on:mouseenter="active = {{ $index }}"
                           x-on:click="remember(@js(['title' => $item['title'], 'url' => $item['url']]))"
                           wire:key="result-{{ $group['key'] }}-{{ $loop->index }}"
                           class="flex items-center gap-3 rounded-md px-2 py-2 text-sm">
                            <flux:icon :name="$item['icon']" variant="mini" class="shrink-0 text-zinc-400" />
                            <span class="min-w-0 flex-1 truncate text-zinc-900 dark:text-white">{{ $item['title'] }}</span>
                            @if ($item['subtitle'])
                                <span class="max-w-[45%] truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $item['subtitle'] }}</span>
                            @endif
                        </a>
                        @php($index++)
                    @endforeach
                </div>
            @endforeach
        </div>

        <div class="hidden items-center gap-4 border-t border-zinc-200 px-4 py-2 text-[11px] text-zinc-500 sm:flex dark:border-zinc-700 dark:text-zinc-400">
            <span><kbd class="font-sans">↑↓</kbd> {{ __('navigate') }}</span>
            <span><kbd class="font-sans">↵</kbd> {{ __('open') }}</span>
            <span><kbd class="font-sans">Esc</kbd> {{ __('close') }}</span>
        </div>
    </flux:modal>
</div>
