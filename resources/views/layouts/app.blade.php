@props(['title' => null])

@php($user = auth()->user())
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
    <a href="#main-content" class="sr-only focus:not-sr-only focus:fixed focus:start-4 focus:top-4 focus:z-50 focus:rounded-md focus:bg-white focus:px-3 focus:py-2 focus:text-sm focus:shadow">
        {{ __('Skip to content') }}
    </a>

    <flux:sidebar sticky collapsible class="border-e border-zinc-200 bg-white dark:border-zinc-800 dark:bg-zinc-900">
        <flux:sidebar.header>
            <flux:sidebar.brand :href="route('dashboard')" :name="config('app.name')" wire:navigate>
                <x-slot:logo>
                    <x-app-logo size="size-6" />
                </x-slot:logo>
            </flux:sidebar.brand>

            <flux:sidebar.collapse class="lg:-me-1.5" />
        </flux:sidebar.header>

        <flux:sidebar.nav>
            @foreach (\App\Support\Navigation::for($user) as $heading => $items)
                <flux:sidebar.group :heading="$heading" class="grid">
                    @foreach ($items as $item)
                        <flux:sidebar.item
                            :icon="$item['icon']"
                            :href="route($item['route'])"
                            :current="request()->routeIs($item['active'])"
                            :tooltip="$item['label']"
                            wire:navigate
                        >
                            {{ $item['label'] }}
                        </flux:sidebar.item>
                    @endforeach
                </flux:sidebar.group>
            @endforeach
        </flux:sidebar.nav>

        <flux:sidebar.spacer />

        <flux:sidebar.nav>
            <flux:sidebar.item icon="cog-6-tooth" :href="route('settings.profile')" :current="request()->routeIs('settings.*')" :tooltip="__('Settings')" wire:navigate>
                {{ __('Settings') }}
            </flux:sidebar.item>
        </flux:sidebar.nav>

    </flux:sidebar>

    @include('partials.topbar')

    <flux:main id="main-content" class="!p-0">
        <div class="mx-auto w-full max-w-7xl px-4 py-6 sm:px-6 lg:px-8 lg:py-8">
            {{ $slot }}
        </div>
    </flux:main>

    <livewire:global-search />

    @persist('toast')
        <flux:toast />
    @endpersist

    @if ($toast = session('toast'))
        <div x-data x-init="$nextTick(() => document.dispatchEvent(new CustomEvent('toast-show', { detail: { duration: 5000, slots: { text: @js($toast['text']) }, dataset: { variant: @js($toast['variant'] ?? 'success') } } })))"></div>
    @endif

    @fluxScripts
</body>
</html>
