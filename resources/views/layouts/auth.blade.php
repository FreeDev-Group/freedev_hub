@props(['title' => null])

<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" class="h-full">
<head>
    @include('partials.head', ['title' => $title])
</head>
<body class="min-h-screen bg-zinc-50 text-zinc-900 antialiased dark:bg-zinc-950 dark:text-zinc-100">
    <div class="flex min-h-screen flex-col items-center justify-center px-4 py-12">
        <a href="{{ url('/') }}" class="mb-8 flex items-center gap-2.5" aria-label="{{ config('app.name') }}">
            <x-app-logo size="size-8" />
            <span class="text-base font-semibold tracking-tight">{{ config('app.name') }}</span>
        </a>

        <main class="w-full max-w-sm rounded-xl border border-zinc-200 bg-white p-6 shadow-xs sm:p-8 dark:border-zinc-800 dark:bg-zinc-900">
            {{ $slot }}
        </main>

        <p class="mt-8 text-xs text-zinc-500 dark:text-zinc-400">
            {{ __('Mentorship, competencies and progress — in one place.') }}
        </p>
    </div>

    @fluxScripts
</body>
</html>
