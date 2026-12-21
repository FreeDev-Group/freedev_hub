{{--
    Persistent top bar: navigation toggle (mobile), global search, quick
    actions, calendar, inbox, notifications, resources, language, appearance
    and profile. Every entry is filtered by the user's permissions.
--}}
@php
    $user = auth()->user();
    $quickActions = \App\Support\QuickActions::for($user);
    $calendarAvailable = app(\App\Services\CalendarEvents::class)->availableTypes($user) !== [];
    $inboxCount = app(\App\Services\OperationalInbox::class)->count($user);
    $showResources = $user->can(\App\Enums\Permission::ViewResources->value) && app(\App\Services\System\Features::class)->enabled(\App\Enums\Feature::ResourceCenter);
    $resourceLinks = $showResources ? \App\Models\Resource::visibleTo($user)->with('category:id,name')->latest('published_at')->limit(6)->get() : collect();
    $locales = \App\Enums\Locale::cases();
    $currentLocale = app()->getLocale();
@endphp

<flux:header sticky class="h-14 border-b border-zinc-200 bg-white/90 !px-3 backdrop-blur sm:!px-4 lg:!px-6 dark:border-zinc-800 dark:bg-zinc-900/90">
    <flux:sidebar.toggle class="lg:hidden" icon="bars-2" inset="left" :aria-label="__('Open navigation')" />

    <a href="{{ route('dashboard') }}" class="ms-1 flex items-center gap-2 lg:hidden" wire:navigate aria-label="{{ config('app.name') }}">
        <x-app-logo size="size-6" />
    </a>

    {{-- Search trigger --}}
    <button type="button"
        x-data x-on:click="$flux.modal('command-palette').show()"
        class="ms-2 flex h-8 min-w-0 items-center gap-2 rounded-lg sm:flex-1 border border-zinc-200 bg-zinc-50 px-2.5 text-start text-sm text-zinc-500 hover:border-zinc-300 hover:text-zinc-700 sm:max-w-sm lg:ms-0 dark:border-zinc-700 dark:bg-zinc-800/60 dark:text-zinc-400 dark:hover:border-zinc-600 dark:hover:text-zinc-200"
        aria-label="{{ __('Search (Ctrl+K)') }}" aria-keyshortcuts="Control+K Meta+K">
        <flux:icon.magnifying-glass variant="micro" class="shrink-0" />
        <span class="hidden truncate sm:inline">{{ __('Search…') }}</span>
        <kbd class="ms-auto hidden rounded border border-zinc-200 bg-white px-1.5 font-sans text-[10px] text-zinc-500 sm:inline dark:border-zinc-600 dark:bg-zinc-900">Ctrl K</kbd>
    </button>

    <flux:spacer />

    <div class="flex items-center gap-0.5">
        @if ($quickActions)
            <flux:dropdown position="bottom" align="end">
                <flux:button size="sm" variant="primary" icon="plus" class="max-sm:!px-2" :aria-label="__('Quick actions')">
                    <span class="hidden sm:inline">{{ __('New') }}</span>
                </flux:button>
                <flux:menu class="min-w-52">
                    <flux:menu.heading>{{ __('Quick actions') }}</flux:menu.heading>
                    @foreach ($quickActions as $action)
                        <flux:menu.item :icon="$action['icon']" :href="$action['url']" wire:navigate>{{ $action['label'] }}</flux:menu.item>
                    @endforeach
                </flux:menu>
            </flux:dropdown>
        @endif

        {{-- Secondary destinations: inline on large screens, grouped on small screens. --}}
        <div class="hidden items-center gap-0.5 md:flex">
            @if ($calendarAvailable)
                <flux:tooltip :content="__('Calendar')" position="bottom">
                    <flux:button size="sm" variant="ghost" square icon="calendar" :href="route('calendar')" wire:navigate :aria-label="__('Calendar')" />
                </flux:tooltip>
            @endif

            <flux:tooltip :content="__('Inbox')" position="bottom">
                <flux:button size="sm" variant="ghost" square class="relative" :href="route('inbox')" wire:navigate :aria-label="$inboxCount ? trans_choice('Inbox, :count item|Inbox, :count items', $inboxCount) : __('Inbox')">
                    <flux:icon.inbox variant="outline" class="size-5" />
                    @if ($inboxCount)
                        <span class="absolute -end-0.5 -top-0.5 flex h-4 min-w-4 items-center justify-center rounded-full bg-zinc-900 px-1 text-[10px] font-semibold leading-none text-white dark:bg-white dark:text-zinc-900">{{ $inboxCount > 99 ? '99+' : $inboxCount }}</span>
                    @endif
                </flux:button>
            </flux:tooltip>
        </div>

        <livewire:messages.indicator />

        <livewire:notifications.bell />

        <div class="hidden items-center gap-0.5 md:flex">
            @if ($showResources)
                <flux:dropdown position="bottom" align="end">
                    <flux:button size="sm" variant="ghost" square icon="squares-2x2" :aria-label="__('FreeDev resources')" />
                    <flux:menu class="min-w-64">
                        <flux:menu.heading>{{ __('Resources and services') }}</flux:menu.heading>
                        @forelse ($resourceLinks as $resource)
                            @if ($resource->url)
                                <flux:menu.item :icon="$resource->icon ?: 'link'" :href="$resource->url" target="_blank" rel="noopener noreferrer">{{ $resource->title }}</flux:menu.item>
                            @elseif ($resource->hasFile())
                                <flux:menu.item :icon="$resource->icon ?: 'document'" :href="route('resources.file', $resource)">{{ $resource->title }}</flux:menu.item>
                            @endif
                        @empty
                            <flux:menu.item disabled>{{ __('No resources published yet') }}</flux:menu.item>
                        @endforelse
                        <flux:menu.separator />
                        <flux:menu.item icon="book-open" :href="route('resources.index')" wire:navigate>{{ __('Open Resource Center') }}</flux:menu.item>
                    </flux:menu>
                </flux:dropdown>
            @endif

            <flux:dropdown position="bottom" align="end">
                <flux:button size="sm" variant="ghost" square icon="language" :aria-label="__('Language')" />
                <flux:menu>
                    <flux:menu.heading>{{ __('Language') }}</flux:menu.heading>
                    @foreach ($locales as $locale)
                        <form method="POST" action="{{ route('locale.update') }}">
                            @csrf
                            <input type="hidden" name="locale" value="{{ $locale->value }}">
                            <flux:menu.item as="button" type="submit" class="w-full" :icon="$currentLocale === $locale->value ? 'check' : null" :aria-current="$currentLocale === $locale->value ? 'true' : null">{{ $locale->label() }}</flux:menu.item>
                        </form>
                    @endforeach
                </flux:menu>
            </flux:dropdown>

            <flux:dropdown x-data position="bottom" align="end">
                <flux:button size="sm" variant="ghost" square :aria-label="__('Appearance')">
                    <flux:icon.sun variant="outline" class="size-5 dark:hidden" />
                    <flux:icon.moon variant="outline" class="hidden size-5 dark:block" />
                </flux:button>
                <flux:menu>
                    <flux:menu.heading>{{ __('Appearance') }}</flux:menu.heading>
                    <flux:menu.item icon="sun" x-on:click="$flux.appearance = 'light'">{{ __('Light') }}</flux:menu.item>
                    <flux:menu.item icon="moon" x-on:click="$flux.appearance = 'dark'">{{ __('Dark') }}</flux:menu.item>
                    <flux:menu.item icon="computer-desktop" x-on:click="$flux.appearance = 'system'">{{ __('System') }}</flux:menu.item>
                </flux:menu>
            </flux:dropdown>
        </div>

        {{-- Small screens: grouped secondary actions. --}}
        <flux:dropdown x-data position="bottom" align="end" class="md:hidden">
            <flux:button size="sm" variant="ghost" square icon="ellipsis-vertical" :aria-label="__('More')" />
            <flux:menu class="min-w-56">
                @if ($calendarAvailable)
                    <flux:menu.item icon="calendar" :href="route('calendar')" wire:navigate>{{ __('Calendar') }}</flux:menu.item>
                @endif
                <flux:menu.item icon="inbox" :href="route('inbox')" wire:navigate>
                    {{ __('Inbox') }}@if ($inboxCount) <flux:badge size="sm" class="ms-2">{{ $inboxCount }}</flux:badge>@endif
                </flux:menu.item>
                @if ($showResources)
                    <flux:menu.item icon="book-open" :href="route('resources.index')" wire:navigate>{{ __('Resource Center') }}</flux:menu.item>
                @endif
                <flux:menu.separator />
                <flux:menu.heading>{{ __('Appearance') }}</flux:menu.heading>
                <flux:menu.item icon="sun" x-on:click="$flux.appearance = 'light'">{{ __('Light') }}</flux:menu.item>
                <flux:menu.item icon="moon" x-on:click="$flux.appearance = 'dark'">{{ __('Dark') }}</flux:menu.item>
                <flux:menu.item icon="computer-desktop" x-on:click="$flux.appearance = 'system'">{{ __('System') }}</flux:menu.item>
                <flux:menu.separator />
                <flux:menu.heading>{{ __('Language') }}</flux:menu.heading>
                @foreach ($locales as $locale)
                    <form method="POST" action="{{ route('locale.update') }}">
                        @csrf
                        <input type="hidden" name="locale" value="{{ $locale->value }}">
                        <flux:menu.item as="button" type="submit" class="w-full" :icon="$currentLocale === $locale->value ? 'check' : null">{{ $locale->label() }}</flux:menu.item>
                    </form>
                @endforeach
            </flux:menu>
        </flux:dropdown>

        <flux:dropdown position="bottom" align="end" class="ms-1">
            <flux:profile :initials="$user->initials()" :chevron="false" :aria-label="__('Account menu')" />
            @include('partials.user-menu')
        </flux:dropdown>
    </div>
</flux:header>
