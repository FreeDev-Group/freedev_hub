{{--
    Confirmation dialog for destructive actions.
    <flux:modal.trigger name="delete-x"><flux:button variant="danger">Delete</flux:button></flux:modal.trigger>
    <x-ui.confirm-dialog name="delete-x" :heading="__('Delete project?')" :description="...">
        <flux:button variant="danger" wire:click="delete">{{ __('Delete') }}</flux:button>
    </x-ui.confirm-dialog>
--}}
@props(['name', 'heading', 'description' => null])

<flux:modal :name="$name" class="w-full max-w-md" {{ $attributes }}>
    <div class="space-y-6">
        <div>
            <flux:heading size="lg">{{ $heading }}</flux:heading>
            @if ($description)
                <flux:text class="mt-2">{{ $description }}</flux:text>
            @endif
        </div>

        <div class="flex justify-end gap-2">
            <flux:modal.close>
                <flux:button variant="ghost">{{ __('Cancel') }}</flux:button>
            </flux:modal.close>
            {{ $slot }}
        </div>
    </div>
</flux:modal>
