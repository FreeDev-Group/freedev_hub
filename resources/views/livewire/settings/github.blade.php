<x-settings-layout :heading="__('GitHub')" :description="__('Link your GitHub account so your repository activity is attributed to you.')">
    <div class="flex flex-col gap-5">
        @if ($account)
            <div class="flex flex-wrap items-center gap-3">
                <flux:icon.check-badge class="text-green-600 dark:text-green-500" />
                <div class="min-w-0 flex-1">
                    <a href="{{ $account->url() }}" target="_blank" rel="noopener noreferrer" class="font-medium text-zinc-900 hover:underline dark:text-white">{{ '@'.$account->login }}</a>
                    <div class="text-xs text-zinc-500">{{ __('Verified :date', ['date' => $account->verified_at->isoFormat('ll')]) }}</div>
                </div>
                <flux:button size="sm" variant="ghost" icon="link-slash" wire:click="unlink" wire:confirm="{{ __('Unlink your GitHub account? Past activity stays recorded but is no longer attributed to you.') }}">{{ __('Unlink') }}</flux:button>
            </div>
            @if ($stats)
                <div class="grid grid-cols-2 gap-3 sm:grid-cols-4">
                    @foreach (\App\Enums\GitHubActivityType::cases() as $type)
                        <x-ui.stat :label="$type->label()" :value="$stats['counts'][$type->value]" />
                    @endforeach
                </div>
            @endif
        @elseif ($available)
            <flux:text>{{ __('GitHub will ask you to authorize the FreeDev Hub app. Only your GitHub user id and login are kept; no access token is stored.') }}</flux:text>
            <div><flux:button variant="primary" icon="link" :href="route('github.connect')">{{ __('Connect GitHub') }}</flux:button></div>
        @else
            <flux:text>{{ __('The GitHub integration is not enabled on this platform.') }}</flux:text>
        @endif

        <flux:callout icon="information-circle" variant="secondary" :heading="__('GitHub activity is an indicator only')" :text="__('Commits, pull requests and reviews never validate tasks, training or competencies. Only your mentor can validate work.')" />
    </div>
</x-settings-layout>
