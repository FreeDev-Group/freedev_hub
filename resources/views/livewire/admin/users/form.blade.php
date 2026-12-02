<div>
    <x-ui.page-header :heading="$title" :breadcrumbs="[__('Users') => route('admin.users.index'), $title => null]" />

    <x-ui.panel class="max-w-2xl">
        <form wire:submit="save" class="flex flex-col gap-5">
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="name" :label="__('Name')" required autocomplete="off" />
                <flux:input wire:model="email" :label="__('Email address')" type="email" required autocomplete="off" />
            </div>

            <div class="grid gap-5 sm:grid-cols-2">
                <flux:select wire:model="role" :label="__('Role')">
                    @foreach ($roles as $option)
                        <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                    @endforeach
                </flux:select>

                <flux:select wire:model="cohort_id" :label="__('Cohort')">
                    <flux:select.option value="">{{ __('No cohort') }}</flux:select.option>
                    @foreach ($cohorts as $option)
                        <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                    @endforeach
                </flux:select>
            </div>

            <flux:select wire:model="locale" :label="__('Language')" class="sm:max-w-[calc(50%-0.625rem)]">
                @foreach ($locales as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>

            @unless ($user)
                <flux:callout icon="envelope" variant="secondary" :text="trans_choice('The user receives an invitation email to choose their password. The link is valid for :count hour and works once.|The user receives an invitation email to choose their password. The link is valid for :count hours and works once.', $invitationHours)" />
            @endunless

            <div class="flex items-center gap-2 border-t border-zinc-200 pt-5 dark:border-zinc-800">
                <flux:button variant="primary" type="submit">{{ $user ? __('Save changes') : __('Create account') }}</flux:button>
                <flux:button variant="ghost" :href="route('admin.users.index')" wire:navigate>{{ __('Cancel') }}</flux:button>
            </div>
        </form>
    </x-ui.panel>
</div>
