@props([
    'title' => 'AI Builds My Website',
    'step' => 'start',
    'project' => null,
    'fullWidth' => false,
    'decor' => false,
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
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@700;800&family=Nunito+Sans:wght@400;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="builder-bg relative min-h-screen overflow-x-hidden antialiased">
    @if ($decor)
        {{-- Floating Playful Decorative Layer (hidden on small mobile so content never crowds) --}}
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 z-0 hidden overflow-hidden md:block">
            <div class="animate-float-slow absolute -top-12 right-[10%] h-40 w-40 rounded-full bg-gradient-to-br from-[#4338F0]/15 to-[#9B5CF6]/20 blur-xl"></div>
            <div class="animate-float-alt absolute bottom-24 left-[4%] h-44 w-44 rounded-full bg-gradient-to-tr from-[#D7F55C]/30 to-[#F9A8D4]/25 blur-2xl"></div>
            <div class="animate-float-slow absolute top-40 right-[6%] h-7 w-16 rounded-full border border-[#9B5CF6]/30 bg-white/80 shadow-sm"></div>
            <svg class="animate-float-alt absolute top-52 left-[6%] h-7 w-7 text-[#D7F55C] drop-shadow-sm" viewBox="0 0 24 24" fill="currentColor">
                <path d="M10 3h4v7h7v4h-7v7h-4v-7H3v-4h7V3z" />
            </svg>
            <span class="animate-float-slow absolute top-28 right-[14%] -rotate-6 rounded-full border border-[#4338F0]/20 bg-[#D7F55C] px-3 py-1 text-[13px] font-semibold text-[#1E1B4B] shadow-sm">
                Menu
            </span>
            <span class="animate-float-alt absolute bottom-40 right-[5%] rotate-6 rounded-full border border-[#9B5CF6]/25 bg-white px-3 py-1 text-[13px] font-semibold text-[#4338F0] shadow-sm">
                Hours
            </span>
            <span class="animate-float-slow absolute top-[62%] left-[3%] -rotate-3 rounded-full border border-[#F9A8D4]/60 bg-[#F9A8D4]/45 px-3 py-1 text-[13px] font-semibold text-[#1E1B4B] shadow-sm">
                Contact
            </span>
        </div>
    @endif

    <header class="relative z-10 border-b border-[#9B5CF6]/20 bg-white/85 backdrop-blur">
        <div class="mx-auto flex w-full max-w-[1200px] flex-wrap items-center justify-between gap-3 px-4 py-4 lg:px-6">
            <a href="{{ route('projects.create') }}" class="flex items-center gap-3 rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#4338F0]">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[#4338F0] font-['Bricolage_Grotesque'] text-sm font-extrabold text-white shadow-sm ring-4 ring-[#D7F55C]/65">
                    AI
                </span>
                <div>
                    <p class="font-['Bricolage_Grotesque'] text-base font-extrabold tracking-tight text-[#1E1B4B]">AI Builds My Website</p>
                    <p class="text-[13px] font-semibold text-[#6B6A8F]">Your business, beautifully online</p>
                </div>
            </a>

            <span class="badge-ready shadow-sm">
                <svg class="h-3.5 w-3.5 shrink-0 text-[#1E1B4B]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                </svg>
                Only what's true about you
            </span>
        </div>

        <x-layout.stepper :current="$step" :project="$project" />
    </header>

    <main class="relative z-10 step-enter {{ $fullWidth ? 'w-full px-4 py-6 lg:px-6' : 'mx-auto w-full max-w-[1200px] px-4 py-7 lg:px-6 lg:py-9' }}">
        @if (session('status'))
            <div role="status" class="mb-6 flex items-center gap-2.5 rounded-[20px] border border-[#4338F0]/20 bg-[#D7F55C]/45 px-5 py-3.5 text-sm font-semibold text-[#1E1B4B]">
                <svg class="h-4 w-4 shrink-0 text-[#4338F0]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                    <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                </svg>
                <span>{{ session('status') }}</span>
            </div>
        @endif

        {{ $slot }}
    </main>
</body>
</html>
