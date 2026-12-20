{{-- Meeting form fields (EditsMeeting). Expects $types, $invitable, $editing. --}}
<div class="grid gap-5 sm:grid-cols-2">
    <flux:select wire:model="type" :label="__('Type')">
        @foreach ($types as $option)<flux:select.option :value="$option->value">{{ $option->label() }}</flux:select.option>@endforeach
    </flux:select>
    <flux:input wire:model="title" :label="__('Title')" required />
</div>
<div class="grid gap-5 sm:grid-cols-2">
    <flux:input type="datetime-local" wire:model="starts_at" :label="__('Starts')" required />
    <flux:input type="datetime-local" wire:model="ends_at" :label="__('Ends')" required />
</div>
<flux:text size="sm" class="-mt-3">{{ __('Times are in your time zone (:zone). Participants see them in theirs.', ['zone' => auth()->user()->timezoneName()]) }}</flux:text>
<div class="grid gap-5 sm:grid-cols-2">
    <flux:input wire:model="location" :label="__('Location')" :placeholder="__('Room, address…')" />
    <flux:input type="url" wire:model="meeting_url" :label="__('External meeting link')" placeholder="https://" />
</div>
<flux:textarea wire:model="agenda" :label="__('Agenda')" rows="3" />
<flux:textarea wire:model="description" :label="__('Description')" rows="2" />
<flux:field>
    <flux:label>{{ __('Participants') }}</flux:label>
    @if ($invitable->isEmpty())
        <flux:text size="sm">{{ __('Nobody you can invite yet.') }}</flux:text>
    @else
        <div class="max-h-48 space-y-2 overflow-y-auto rounded-lg border border-zinc-200 p-3 dark:border-zinc-700">
            <flux:checkbox.group wire:model="participant_ids">
                @foreach ($invitable as $person)
                    <flux:checkbox :value="(string) $person->id" :label="$person->name.' · '.($person->primaryRole()?->label() ?? '')" />
                @endforeach
            </flux:checkbox.group>
        </div>
    @endif
    <flux:error name="participant_ids" />
</flux:field>
@if ($editing)
    <flux:input wire:model="reason" :label="__('Reason for the change (optional)')" />
@endif
