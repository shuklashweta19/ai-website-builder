@props([
    'title' => 'AI Builds My Website',
    'step' => 'start',
    'project' => null,
])

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ config('app.name', 'AI Website Builder') }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Nunito+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-fm-bg text-fm-text antialiased">
    <header class="border-b border-fm-primary/10 bg-fm-surface/90 backdrop-blur">
        <div class="mx-auto flex max-w-5xl items-center justify-between gap-4 px-4 py-4 sm:px-6">
            <a href="{{ route('projects.create') }}" class="flex items-center gap-3 rounded-lg focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-fm-primary">
                <span class="flex h-9 w-9 items-center justify-center rounded-xl bg-fm-primary text-white font-bold text-sm">AI</span>
                <div>
                    <p class="text-sm font-bold tracking-tight text-fm-text">AI Builds My Website</p>
                    <p class="text-xs text-fm-muted">Fresh Minimal · Facts-first builder</p>
                </div>
            </a>

            <span class="inline-flex items-center gap-1.5 rounded-full bg-fm-primary-soft/60 px-3 py-1 text-xs font-semibold text-fm-primary">
                <svg class="h-3.5 w-3.5" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                </svg>
                Never invents facts
            </span>
        </div>

        <x-layout.stepper :current="$step" :project="$project" />
    </header>

    <main class="mx-auto max-w-5xl px-4 py-8 sm:px-6 sm:py-10">
        @if (session('status'))
            <div role="status" class="mb-6 flex items-center gap-2 rounded-xl border border-fm-primary/20 bg-fm-primary-soft/50 px-4 py-3 text-sm font-medium text-fm-primary">
                <svg class="h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                </svg>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        {{ $slot }}
    </main>
</body>
</html>
