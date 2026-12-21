{{-- New direct message --}}
<flux:modal name="msg-new" class="w-full max-w-md">
    <div class="space-y-4">
        <div>
            <flux:heading size="lg">{{ __('New message') }}</flux:heading>
            <flux:text class="mt-1">{{ __('You can write to your mentor or mentees, members of your projects, mentors and administrators.') }}</flux:text>
        </div>
        <flux:input icon="magnifying-glass" wire:model.live.debounce.300ms="contactSearch" :placeholder="__('Search by name or @username')" :aria-label="__('Search people')" />
        <flux:error name="recipient" />
        <ul class="-mx-2 max-h-80 overflow-y-auto" aria-label="{{ __('People') }}">
            @forelse ($contacts as $contact)
                <li wire:key="contact-{{ $contact->id }}">
                    <button type="button" wire:click="openContact({{ $contact->id }})" class="flex w-full items-center gap-3 rounded-md px-2 py-2 text-start hover:bg-zinc-100 dark:hover:bg-zinc-800">
                        <flux:avatar size="sm" :name="$contact->name" :initials="$contact->initials()" />
                        <span class="min-w-0 flex-1">
                            <span class="block truncate text-sm font-medium text-zinc-900 dark:text-white">{{ $contact->name }}</span>
                            <span class="block truncate text-xs text-zinc-500 dark:text-zinc-400">{{ '@'.$contact->username }} · {{ $contact->primaryRole()?->label() }}</span>
                        </span>
                    </button>
                </li>
            @empty
                <li class="px-2 py-6 text-center text-sm text-zinc-500">{{ __('Nobody you can write to matches this search.') }}</li>
            @endforelse
        </ul>
    </div>
</flux:modal>

{{-- Create or edit a channel --}}
<flux:modal name="msg-channel" class="w-full max-w-md">
    <form wire:submit="saveChannel" class="space-y-5">
        <flux:heading size="lg">{{ $channelScope ? __('New channel') : __('Edit channel') }}</flux:heading>
        <flux:input wire:model="channelName" :label="__('Name')" maxlength="60" required />
        <flux:input wire:model="channelTopic" :label="__('Topic')" maxlength="255" :placeholder="__('What is this channel about?')" />
        @if ($channelScope)
            <flux:select wire:model="channelKind" :label="__('Purpose')">
                @foreach ($channelKinds as $kind)
                    <flux:select.option :value="$kind->value">{{ $kind->label() }}</flux:select.option>
                @endforeach
            </flux:select>
            <flux:text size="sm">{{ __('Members of the project or cohort can read the channel. In announcement channels, only managers post.') }}</flux:text>
        @endif
        <div class="flex justify-end gap-2">
            <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
            <flux:button type="submit" variant="primary">{{ __('Save') }}</flux:button>
        </div>
    </form>
</flux:modal>

{{-- Report a message --}}
<flux:modal name="msg-report" class="w-full max-w-md">
    <form wire:submit="report" class="space-y-5">
        <div>
            <flux:heading size="lg">{{ __('Report this message') }}</flux:heading>
            <flux:text class="mt-1">{{ __('Moderators will see this message and your report, not the rest of the conversation.') }}</flux:text>
        </div>
        <flux:radio.group wire:model="reportReason" :label="__('Reason')">
            @foreach ($reasons as $reason)
                <flux:radio :value="$reason->value" :label="$reason->label()" />
            @endforeach
        </flux:radio.group>
        <flux:textarea wire:model="reportDetails" :label="__('Details (optional)')" rows="3" maxlength="1000" />
        <div class="flex justify-end gap-2">
            <flux:modal.close><flux:button variant="ghost">{{ __('Cancel') }}</flux:button></flux:modal.close>
            <flux:button type="submit" variant="danger">{{ __('Report') }}</flux:button>
        </div>
    </form>
</flux:modal>

<x-ui.confirm-dialog name="msg-delete" :heading="__('Delete this message?')" :description="__('Its text and attachments are removed for everyone. Replies stay in the conversation.')">
    <flux:button variant="danger" wire:click="delete">{{ __('Delete') }}</flux:button>
</x-ui.confirm-dialog>

{{-- Edit history --}}
<flux:modal name="msg-history" class="w-full max-w-lg">
    <div class="space-y-4">
        <flux:heading size="lg">{{ __('Edit history') }}</flux:heading>
        @if ($history && ! $history->deleted_at)
            <ol class="space-y-3">
                <li class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700">
                    <div class="mb-1 text-xs font-medium text-zinc-500">{{ __('Current version') }} · {{ $history->edited_at?->isoFormat('lll') }}</div>
                    <p class="whitespace-pre-wrap break-words text-sm">{{ $history->body }}</p>
                </li>
                @foreach ($history->revisions as $revision)
                    <li class="rounded-md border border-zinc-200 p-3 dark:border-zinc-700" wire:key="rev-{{ $revision->id }}">
                        <div class="mb-1 text-xs text-zinc-500">{{ __('Replaced on :date', ['date' => $revision->created_at->isoFormat('lll')]) }}</div>
                        <p class="whitespace-pre-wrap break-words text-sm text-zinc-600 dark:text-zinc-300">{{ $revision->body }}</p>
                    </li>
                @endforeach
            </ol>
        @endif
    </div>
</flux:modal>

{{-- Conversation details --}}
@if ($conversation)
    <flux:modal name="msg-info" flyout position="right" class="w-full max-w-sm">
        <div class="space-y-6">
            <div>
                <flux:heading size="lg">{{ $conversation->title($user) }}</flux:heading>
                <flux:text class="mt-1">{{ $conversation->type->label() }}@if ($conversation->scopeLabel()) · {{ $conversation->scopeLabel() }}@endif</flux:text>
                @if ($conversation->topic)
                    <flux:text class="mt-2">{{ $conversation->topic }}</flux:text>
                @endif
            </div>

            @if ($conversation->isDirect() && $counterpart)
                <div class="flex items-center gap-3">
                    <flux:avatar :name="$counterpart->name" :initials="$counterpart->initials()" />
                    <div>
                        <div class="text-sm font-medium">{{ $counterpart->name }}</div>
                        <div class="text-xs text-zinc-500">{{ '@'.$counterpart->username }} · {{ $online ? __('Online') : __('Offline') }}</div>
                    </div>
                </div>
            @endif

            @if (! $conversation->isDirect())
                <div>
                    <flux:heading size="sm" class="mb-2">{{ trans_choice(':count member|:count members', $audience->count(), ['count' => $audience->count()]) }}</flux:heading>
                    <ul class="max-h-56 space-y-1.5 overflow-y-auto">
                        @foreach ($audience->sortBy('name') as $member)
                            <li class="flex items-center gap-2 text-sm" wire:key="member-{{ $member->id }}">
                                <flux:avatar size="xs" :name="$member->name" :initials="$member->initials()" />
                                <span class="truncate">{{ $member->name }}</span>
                                <span class="truncate text-xs text-zinc-400">{{ '@'.$member->username }}</span>
                            </li>
                        @endforeach
                    </ul>
                </div>
            @endif

            <div>
                <flux:heading size="sm" class="mb-2">{{ __('Pinned messages') }}</flux:heading>
                @forelse ($pinned as $pin)
                    <a href="{{ route('messages.index', ['conversation' => $conversation->id, 'message' => $pin->id]) }}" wire:navigate wire:key="pin-{{ $pin->id }}" class="mb-1.5 block rounded-md border border-zinc-200 p-2 text-xs hover:border-zinc-300 dark:border-zinc-700">
                        <span class="font-medium">{{ $pin->author?->name }}</span>: {{ \Illuminate\Support\Str::limit($pin->body, 120) }}
                    </a>
                @empty
                    <flux:text size="sm">{{ __('No pinned messages.') }}</flux:text>
                @endforelse
            </div>

            <flux:text size="sm">
                @if ($conversation->type->isChannel())
                    {{ __('Members of the project or cohort can read this channel. Administrators can open organizational channels for moderation.') }}
                @else
                    {{ __('Only the participants can read this conversation. Administrators see a message only if a participant reports it.') }}
                @endif
            </flux:text>
        </div>
    </flux:modal>
@endif
