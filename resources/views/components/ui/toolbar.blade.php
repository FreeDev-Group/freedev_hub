{{-- Search and filter bar placed above a table inside a panel. --}}
<div {{ $attributes->class('flex flex-col gap-3 border-b border-zinc-200 px-5 py-3 sm:flex-row sm:flex-wrap sm:items-center dark:border-zinc-800') }}>
    {{ $slot }}
</div>
