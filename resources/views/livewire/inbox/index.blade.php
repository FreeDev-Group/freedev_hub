@php($tones = ['blue' => 'bg-blue-500', 'red' => 'bg-red-500', 'amber' => 'bg-amber-500', 'violet' => 'bg-violet-500', 'zinc' => 'bg-zinc-400'])
<div>
    <x-ui.page-header :heading="__('Inbox')" :description="__('Work waiting on you: reviews, blockers, deadlines and follow-ups.')" />

    @if ($sections === [])
        <x-ui.panel>
            <x-ui.empty-state icon="inbox" :heading="__('Inbox zero')" :description="__('Nothing needs your attention right now. New reviews, blockers and deadlines will appear here.')" />
        </x-ui.panel>
    @else
        <div class="grid gap-4 lg:grid-cols-2">
            @foreach ($sections as $section)
                <x-ui.panel :padded="false" wire:key="inbox-{{ $section['key'] }}">
                    <header class="flex items-center justify-between gap-3 border-b border-zinc-200 px-5 py-3 dark:border-zinc-800">
                        <div class="flex items-center gap-2">
                            <flux:icon :name="$section['icon']" variant="mini" class="text-zinc-400" />
                            <flux:heading level="2">{{ $section['label'] }}</flux:heading>
                            <flux:badge size="sm">{{ $section['count'] }}</flux:badge>
                        </div>
                        @if ($section['url'])
                            <flux:link :href="$section['url']" wire:navigate class="text-sm">{{ __('Open') }}</flux:link>
                        @endif
                    </header>
                    <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                        @foreach ($section['items'] as $item)
                            <li>
                                <a href="{{ $item['url'] }}" wire:navigate class="flex items-center gap-3 px-5 py-2.5 hover:bg-zinc-50 dark:hover:bg-zinc-800/40">
                                    <span class="size-2 shrink-0 rounded-full {{ $tones[$item['tone']] ?? 'bg-zinc-400' }}" aria-hidden="true"></span>
                                    <span class="min-w-0 flex-1">
                                        <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $item['title'] }}</span>
                                        @if ($item['subtitle'])
                                            <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $item['subtitle'] }}</span>
                                        @endif
                                    </span>
                                    <flux:icon.chevron-right variant="micro" class="text-zinc-400" />
                                </a>
                            </li>
                        @endforeach
                    </ul>
                    @if ($section['count'] > $section['items']->count())
                        <div class="border-t border-zinc-200 px-5 py-2 text-xs text-zinc-500 dark:border-zinc-800">
                            {{ __('Showing :shown of :total.', ['shown' => $section['items']->count(), 'total' => $section['count']]) }}
                        </div>
                    @endif
                </x-ui.panel>
            @endforeach
        </div>
    @endif
</div>
