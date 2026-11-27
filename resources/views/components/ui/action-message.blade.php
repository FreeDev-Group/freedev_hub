{{-- Transient confirmation shown after a Livewire event, e.g. on="profile-updated". --}}
@props(['on'])

<div
    x-data="{ shown: false, timeout: null }"
    x-init="@this.on('{{ $on }}', () => { clearTimeout(timeout); shown = true; timeout = setTimeout(() => { shown = false }, 2500); })"
    x-show="shown"
    x-transition.opacity.out.duration.1000ms
    style="display: none"
    role="status"
    {{ $attributes->class('flex items-center gap-1.5 text-sm text-emerald-600 dark:text-emerald-400') }}
>
    <flux:icon.check-circle variant="mini" />
    {{ $slot->isEmpty() ? __('Saved.') : $slot }}
</div>
