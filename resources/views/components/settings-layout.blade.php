{{-- Shared shell for settings pages. --}}
@props(['heading', 'description' => null])

<div>
<x-ui.page-header :heading="__('Settings')" :description="__('Manage your account and preferences.')" />

<div class="flex flex-col gap-8 md:flex-row">
    <nav class="w-full shrink-0 md:w-52" aria-label="{{ __('Settings') }}">
        <flux:navlist>
            <flux:navlist.item icon="user" :href="route('settings.profile')" :current="request()->routeIs('settings.profile')" wire:navigate>{{ __('Profile') }}</flux:navlist.item>
            <flux:navlist.item icon="key" :href="route('settings.password')" :current="request()->routeIs('settings.password')" wire:navigate>{{ __('Password') }}</flux:navlist.item>
            <flux:navlist.item icon="shield-check" :href="route('settings.two-factor')" :current="request()->routeIs('settings.two-factor')" wire:navigate>{{ __('Two-factor') }}</flux:navlist.item>
            <flux:navlist.item icon="bell" :href="route('settings.notifications')" :current="request()->routeIs('settings.notifications')" wire:navigate>{{ __('Notifications') }}</flux:navlist.item>
            @if (app(\App\Services\GitHub\GitHubClient::class)->canLinkAccounts() || auth()->user()->githubAccount()->exists())
                <flux:navlist.item icon="code-bracket" :href="route('settings.github')" :current="request()->routeIs('settings.github')" wire:navigate>{{ __('GitHub') }}</flux:navlist.item>
            @endif
            <flux:navlist.item icon="swatch" :href="route('settings.appearance')" :current="request()->routeIs('settings.appearance')" wire:navigate>{{ __('Appearance') }}</flux:navlist.item>
        </flux:navlist>
    </nav>

    <x-ui.panel class="min-w-0 flex-1 md:max-w-2xl" :heading="$heading" :description="$description">
        {{ $slot }}
    </x-ui.panel>
</div>
</div>
