{{--
    Page title bar with optional breadcrumbs and actions.
    <x-ui.page-header :heading="__('Projects')" :description="..." :breadcrumbs="[__('Workspace') => route('dashboard'), __('Projects') => null]">
        <x-slot:actions>...</x-slot:actions>
    </x-ui.page-header>
--}}
@props(['heading', 'description' => null, 'breadcrumbs' => []])

<header {{ $attributes->class('mb-6 flex flex-col gap-4 sm:flex-row sm:items-end sm:justify-between lg:mb-8') }}>
    <div class="min-w-0">
        @if ($breadcrumbs)
            <flux:breadcrumbs class="mb-2">
                @foreach ($breadcrumbs as $label => $href)
                    <flux:breadcrumbs.item :href="$href">{{ $label }}</flux:breadcrumbs.item>
                @endforeach
            </flux:breadcrumbs>
        @endif

        <flux:heading size="xl" level="1" class="truncate">{{ $heading }}</flux:heading>

        @if ($description)
            <flux:text class="mt-1">{{ $description }}</flux:text>
        @endif
    </div>

    @isset($actions)
        <div class="flex shrink-0 flex-wrap items-center gap-2">{{ $actions }}</div>
    @endisset
</header>
