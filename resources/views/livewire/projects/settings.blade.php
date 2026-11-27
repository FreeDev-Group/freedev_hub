<div class="grid gap-6 lg:grid-cols-2">
    <x-ui.panel :heading="__('Project details')" class="lg:row-span-2">
        <form wire:submit="save" class="flex flex-col gap-5">
            <flux:input wire:model="name" :label="__('Name')" required />
            <flux:textarea wire:model="description" :label="__('Description')" rows="3" />
            <flux:select wire:model="status" :label="__('Status')">
                @foreach ($statuses as $option)
                    <flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <div class="grid gap-5 sm:grid-cols-2">
                <flux:input wire:model="starts_on" :label="__('Start date')" type="date" />
                <flux:input wire:model="due_on" :label="__('Due date')" type="date" />
            </div>
            <div><flux:button variant="primary" type="submit">{{ __('Save changes') }}</flux:button></div>
        </form>
    </x-ui.panel>

    <x-ui.panel :heading="__('Members')" :padded="false">
        <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
            @foreach ($memberships as $membership)
                <li class="flex items-center gap-3 px-5 py-3" wire:key="member-{{ $membership->id }}">
                    <flux:avatar size="xs" :name="$membership->user->name" :initials="$membership->user->initials()" />
                    <div class="min-w-0 flex-1">
                        <div class="truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $membership->user->name }}</div>
                        @if ($membership->user->cohort)
                            <div class="text-xs text-zinc-500">{{ $membership->user->cohort->name }}</div>
                        @endif
                    </div>
                    <x-ui.badge :value="$membership->role" />
                    <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeMember({{ $membership->id }})" wire:confirm="{{ __('Remove :name from the project?', ['name' => $membership->user->name]) }}" :aria-label="__('Remove :name', ['name' => $membership->user->name])" />
                </li>
            @endforeach
        </ul>
        <form wire:submit="addMember" class="flex flex-col gap-2 border-t border-zinc-200 p-4 sm:flex-row dark:border-zinc-800">
            <flux:select wire:model.live="member_role" class="sm:max-w-36" :aria-label="__('Role')">
                <flux:select.option value="member">{{ __('Mentee') }}</flux:select.option>
                <flux:select.option value="lead">{{ __('Lead mentor') }}</flux:select.option>
            </flux:select>
            <flux:select wire:model="member_id" class="flex-1" :aria-label="__('Person')">
                <flux:select.option value="">{{ $candidates->isEmpty() ? __('No one available') : __('Select a person') }}</flux:select.option>
                @foreach ($candidates as $option)
                    <flux:select.option :value="$option->id">{{ $option->name }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:button type="submit" icon="plus">{{ __('Add') }}</flux:button>
        </form>
        @error('member_id')
            <div class="px-4 pb-4"><flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /></div>
        @enderror
    </x-ui.panel>

    <x-ui.panel :heading="__('GitHub repositories')" :description="__('Linked for reference. Activity sync arrives with the GitHub integration.')" :padded="false">
        @if ($repositories->isEmpty())
            <flux:text size="sm" class="px-5 py-4">{{ __('No repository linked.') }}</flux:text>
        @else
            <ul class="divide-y divide-zinc-100 dark:divide-zinc-800">
                @foreach ($repositories as $repo)
                    <li class="flex items-center gap-3 px-5 py-3 text-sm" wire:key="repo-{{ $repo->id }}">
                        <flux:icon.code-bracket variant="micro" class="text-zinc-400" />
                        <a href="{{ $repo->url() }}" target="_blank" rel="noopener noreferrer" class="flex-1 truncate font-medium text-zinc-900 hover:underline dark:text-white">{{ $repo->full_name }}</a>
                        <flux:button size="xs" variant="ghost" icon="x-mark" wire:click="removeRepository({{ $repo->id }})" wire:confirm="{{ __('Unlink :name?', ['name' => $repo->full_name]) }}" :aria-label="__('Unlink :name', ['name' => $repo->full_name])" />
                    </li>
                @endforeach
            </ul>
        @endif
        <form wire:submit="addRepository" class="flex gap-2 border-t border-zinc-200 p-4 dark:border-zinc-800">
            <flux:input wire:model="repository" placeholder="owner/repository" class="flex-1" :aria-label="__('Repository')" />
            <flux:button type="submit" icon="link">{{ __('Link') }}</flux:button>
        </form>
        @error('repository')
            <div class="px-4 pb-4"><flux:callout variant="danger" icon="exclamation-triangle" :heading="$message" /></div>
        @enderror
    </x-ui.panel>
</div>
