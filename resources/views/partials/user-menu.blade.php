@php($user = auth()->user())
<flux:menu class="min-w-60">
    <div class="flex items-center gap-2 px-1 py-1.5 text-start text-sm">
        <flux:avatar size="sm" :name="$user->name" :initials="$user->initials()" />
        <div class="grid min-w-0 flex-1 leading-tight">
            <span class="truncate font-medium text-zinc-900 dark:text-white">{{ $user->name }}</span>
            <span class="truncate text-xs text-zinc-500 dark:text-zinc-400">{{ $user->email }}</span>
        </div>
    </div>

    <flux:menu.separator />

    @if ($role = $user->primaryRole())
        <div class="px-2 pb-1.5"><x-ui.badge :value="$role" /></div>
    @endif
    @if ($user->can(\App\Enums\Permission::ViewOwnProgress->value))
        <flux:menu.item :href="route('progress.show')" icon="chart-bar" wire:navigate>{{ __('My progress') }}</flux:menu.item>
    @endif
    <flux:menu.item :href="route('notifications.index')" icon="bell" wire:navigate>{{ __('Notifications') }}</flux:menu.item>
    <flux:menu.item :href="route('settings.profile')" icon="cog-6-tooth" wire:navigate>{{ __('Settings') }}</flux:menu.item>

    <flux:menu.separator />

    <form method="POST" action="{{ route('logout') }}" class="w-full">
        @csrf
        <flux:menu.item as="button" type="submit" icon="arrow-right-start-on-rectangle" class="w-full" data-test="logout-button">
            {{ __('Log out') }}
        </flux:menu.item>
    </form>
</flux:menu>
