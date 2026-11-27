{{--
    Table header cell. Pass `sortable` (column key) plus the component's
    $sortBy / $sortDirection to render an accessible sort toggle:
    <x-ui.table.th sortable="name" :sort-by="$sortBy" :sort-direction="$sortDirection">Name</x-ui.table.th>
--}}
@props(['align' => 'start', 'sortable' => null, 'sortBy' => null, 'sortDirection' => 'asc'])

@php($active = $sortable !== null && $sortBy === $sortable)

<th scope="col"
    @if ($sortable) aria-sort="{{ $active ? ($sortDirection === 'desc' ? 'descending' : 'ascending') : 'none' }}" @endif
    {{ $attributes->class([
        'whitespace-nowrap px-5 py-2.5 text-xs font-medium text-zinc-500 dark:text-zinc-400',
        'text-start' => $align === 'start',
        'text-end' => $align === 'end',
    ]) }}>
    @if ($sortable)
        <button type="button" wire:click="sort('{{ $sortable }}')" class="group -mx-1 inline-flex items-center gap-1 rounded px-1 hover:text-zinc-900 dark:hover:text-white {{ $active ? 'text-zinc-900 dark:text-white' : '' }}">
            {{ $slot }}
            <flux:icon :name="$active ? ($sortDirection === 'desc' ? 'chevron-down' : 'chevron-up') : 'chevron-up-down'" variant="micro" class="{{ $active ? '' : 'opacity-40 group-hover:opacity-100' }}" />
        </button>
    @else
        {{ $slot }}
    @endif
</th>
