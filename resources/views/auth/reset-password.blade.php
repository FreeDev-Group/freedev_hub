<x-layouts::auth :title="__('Reset password')">
    <div class="mb-6">
        <flux:heading size="lg" level="1">{{ __('Choose a new password') }}</flux:heading>
    </div>

    <form method="POST" action="{{ route('password.update') }}" class="flex flex-col gap-5">
        @csrf
        <input type="hidden" name="token" value="{{ $request->route('token') }}">

        <flux:input name="email" :label="__('Email address')" type="email" :value="old('email', $request->email)" required autocomplete="email" />
        <flux:input name="password" :label="__('New password')" type="password" required autocomplete="new-password" viewable />
        <flux:input name="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" viewable />

        <flux:button variant="primary" type="submit" class="w-full">{{ __('Reset password') }}</flux:button>
    </form>
</x-layouts::auth>
