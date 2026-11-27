{{-- Renders any enum implementing App\Enums\Contracts\HasBadge. --}}
@props(['value'])

<flux:badge size="sm" :color="$value->color()" {{ $attributes }}>{{ $value->label() }}</flux:badge>
