@props(['size' => 'size-7'])

@if (app(\App\Services\System\SystemSettings::class)->get('general.logo_path'))
    <img src="{{ route('branding.logo', ['v' => substr(md5((string) app(\App\Services\System\SystemSettings::class)->get('general.logo_path')), 0, 8)]) }}" alt="" {{ $attributes->class([$size, 'rounded-md object-contain']) }} aria-hidden="true">
@else
<span {{ $attributes->class([$size, 'inline-flex items-center justify-center rounded-md bg-zinc-900 text-white dark:bg-white dark:text-zinc-900']) }} aria-hidden="true">
    <svg viewBox="0 0 24 24" fill="none" class="size-4/6" stroke="currentColor" stroke-width="2.25" stroke-linecap="round" stroke-linejoin="round">
        <path d="M8 7 3 12l5 5" />
        <path d="m16 7 5 5-5 5" />
        <path d="M13.5 5 10.5 19" class="text-accent" stroke="var(--color-accent)" />
    </svg>
</span>
@endif
