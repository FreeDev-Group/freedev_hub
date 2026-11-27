<x-layouts::auth :title="__('Confirm password')">
    <div class="mb-6">
        <flux:heading size="lg" level="1">{{ __('Confirm your password') }}</flux:heading>
        <flux:text class="mt-1">{{ __('This area contains sensitive settings. Confirm your password to continue.') }}</flux:text>
    </div>

    <form method="POST" action="{{ route('password.confirm.store') }}" class="flex flex-col gap-5">
        @csrf
        <flux:input name="password" :label="__('Password')" type="password" required autofocus autocomplete="current-password" viewable />
        <flux:button variant="primary" type="submit" class="w-full">{{ __('Confirm') }}</flux:button>
    </form>
</x-layouts::auth>
