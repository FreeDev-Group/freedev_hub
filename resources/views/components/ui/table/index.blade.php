{{--
    Accessible, responsive data table.
    <x-ui.table>
        <x-slot:head><x-ui.table.th>Name</x-ui.table.th></x-slot:head>
        <tr><x-ui.table.td>...</x-ui.table.td></tr>
    </x-ui.table>
--}}
@props(['caption' => null])

<div {{ $attributes->class('overflow-x-auto') }}>
    <table class="w-full min-w-full text-start text-sm">
        @if ($caption)
            <caption class="sr-only">{{ $caption }}</caption>
        @endif
        <thead class="border-b border-zinc-200 dark:border-zinc-800">
            <tr>{{ $head }}</tr>
        </thead>
        <tbody class="divide-y divide-zinc-100 dark:divide-zinc-800">
            {{ $slot }}
        </tbody>
    </table>
</div>
