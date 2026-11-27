@props(['paginator'])

@if ($paginator->hasPages())
    <div {{ $attributes->class('border-t border-zinc-200 px-5 py-3 dark:border-zinc-800') }}>
        {{ $paginator->links() }}
    </div>
@endif
