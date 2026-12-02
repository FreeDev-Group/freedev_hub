<x-layouts::auth :title="__('Activate your account')">
    @if ($user)
        <div class="mb-6">
            <flux:heading size="lg" level="1">{{ __('Welcome, :name', ['name' => $user->name]) }}</flux:heading>
            <flux:text class="mt-1">{{ __('Choose a password to activate your account.') }}</flux:text>
        </div>

        <form method="POST" action="{{ route('invitation.store') }}" class="flex flex-col gap-5" x-data="{ submitting: false }" x-on:submit="submitting = true">
            @csrf
            <input type="hidden" name="token" value="{{ $token }}">
            <input type="hidden" name="email" value="{{ $user->email }}">

            <flux:input :label="__('Email address')" type="email" :value="$user->email" readonly disabled autocomplete="username" />
            <flux:input name="password" :label="__('Password')" type="password" required autofocus autocomplete="new-password" viewable
                :description="__('At least 8 characters.')" />
            <flux:input name="password_confirmation" :label="__('Confirm password')" type="password" required autocomplete="new-password" viewable />

            <flux:button variant="primary" type="submit" class="w-full" x-bind:disabled="submitting">{{ __('Activate my account') }}</flux:button>

            @if ($user->invitation_expires_at)
                <flux:text size="sm" class="text-center">{{ __('This link expires :time.', ['time' => $user->invitation_expires_at->diffForHumans()]) }}</flux:text>
            @endif
        </form>
    @else
        <div class="space-y-4 text-center">
            <div class="mx-auto flex size-10 items-center justify-center rounded-full bg-amber-50 text-amber-600 dark:bg-amber-500/10 dark:text-amber-400">
                <flux:icon.exclamation-triangle variant="mini" />
            </div>
            <flux:heading size="lg" level="1">{{ __('This invitation link is no longer valid') }}</flux:heading>
            <flux:text>{{ __('It may have expired, been replaced by a newer invitation or already been used. Ask your administrator to send a new invitation.') }}</flux:text>
            @error('password')
                <flux:text class="text-red-600 dark:text-red-400">{{ $message }}</flux:text>
            @enderror
            <flux:button variant="ghost" :href="route('login')" class="w-full">{{ __('Already activated? Log in') }}</flux:button>
        </div>
    @endif
</x-layouts::auth>
