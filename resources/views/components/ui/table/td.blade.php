@props(['align' => 'start'])

<td {{ $attributes->class([
    'whitespace-nowrap px-5 py-3 text-zinc-700 dark:text-zinc-300',
    'text-start' => $align === 'start',
    'text-end' => $align === 'end',
]) }}>{{ $slot }}</td>
