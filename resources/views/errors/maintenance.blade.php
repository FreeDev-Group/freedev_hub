<x-layouts::auth :title="__('Maintenance')">
    <div class="space-y-3 text-center">
        <flux:icon.wrench-screwdriver class="mx-auto text-zinc-400" />
        <flux:heading size="lg" level="1">{{ __('We’ll be back shortly') }}</flux:heading>
        <flux:text>{{ $message ?: __('The platform is undergoing scheduled maintenance.') }}</flux:text>
        @auth
            <form method="POST" action="{{ route('logout') }}">
                @csrf
                <flux:button size="sm" variant="ghost" type="submit">{{ __('Log out') }}</flux:button>
            </form>
        @endauth
    </div>
</x-layouts::auth>
