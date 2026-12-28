@props([
    'title' => 'AI Builds My Website',
    'step' => 'start',
    'project' => null,
    'fullWidth' => false,
    'decor' => false,
    'showStepper' => true,
])

<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="color-scheme" content="light dark">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>{{ $title }} — {{ config('app.name', 'AI Website Builder') }}</title>

    <script>
        (function () {
            try {
                var saved = localStorage.getItem('builder-theme');
                var theme = (saved === 'dark' || saved === 'light')
                    ? saved
                    : (window.matchMedia && window.matchMedia('(prefers-color-scheme: dark)').matches ? 'dark' : 'light');
                document.documentElement.dataset.theme = theme;
                document.documentElement.style.colorScheme = theme;
            } catch (e) {
                document.documentElement.dataset.theme = 'light';
                document.documentElement.style.colorScheme = 'light';
            }
        })();
    </script>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Bricolage+Grotesque:wght@700;800&family=Nunito+Sans:wght@400;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="builder-bg relative min-h-screen overflow-x-hidden antialiased">
    @if ($decor)
        {{-- Floating Playful Decorative Layer (hidden on small mobile so content never crowds) --}}
        <div aria-hidden="true" class="pointer-events-none fixed inset-0 z-0 hidden overflow-hidden md:block">
            <div class="animate-float-slow absolute -top-12 right-[10%] h-40 w-40 rounded-full blur-xl" style="background: radial-gradient(circle, var(--glow-indigo), transparent 70%);"></div>
            <div class="animate-float-alt absolute bottom-24 left-[4%] h-44 w-44 rounded-full blur-2xl" style="background: radial-gradient(circle, var(--glow-lime), transparent 70%);"></div>
            <div class="animate-float-slow builder-surface absolute top-40 right-[6%] h-7 w-16 rounded-full border opacity-85 shadow-sm"></div>
            <svg class="animate-float-alt absolute top-52 left-[6%] h-7 w-7 text-[var(--highlight)] opacity-85 drop-shadow-sm" viewBox="0 0 24 24" fill="currentColor">
                <path d="M10 3h4v7h7v4h-7v7h-4v-7H3v-4h7V3z" />
            </svg>
            <span class="animate-float-slow absolute top-28 right-[14%] -rotate-6 rounded-full border border-[var(--border)] bg-[var(--highlight)] px-3 py-1 text-[13px] font-semibold text-[var(--highlight-text)] shadow-sm">
                Menu
            </span>
            <span class="animate-float-alt builder-surface absolute bottom-40 right-[5%] rotate-6 rounded-full border px-3 py-1 text-[13px] font-semibold text-[var(--primary-text)] shadow-sm">
                Hours
            </span>
            <span class="animate-float-slow badge-pink absolute top-[62%] left-[3%] -rotate-3 border border-[var(--border)] px-3 py-1 text-[13px] shadow-sm">
                Contact
            </span>
        </div>
    @endif

    <header class="builder-header relative z-10 border-b backdrop-blur">
        <div class="mx-auto flex w-full max-w-[1200px] flex-wrap items-center justify-between gap-3 px-4 py-4 lg:px-6">
            <a href="{{ route('projects.create') }}" class="flex items-center gap-3 rounded-xl focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]">
                <span class="flex h-10 w-10 shrink-0 items-center justify-center rounded-2xl bg-[var(--primary-dark)] font-['Bricolage_Grotesque'] text-sm font-extrabold text-[var(--on-primary)] shadow-sm ring-4 ring-[var(--highlight)]/65">
                    AI
                </span>
                <div>
                    <p class="font-['Bricolage_Grotesque'] text-base font-extrabold tracking-tight text-[var(--text)]">AI Builds My Website</p>
                    <p class="text-[13px] font-semibold text-[var(--muted)]">Your business, beautifully online</p>
                </div>
            </a>

            <div class="flex flex-wrap items-center justify-end gap-2 sm:gap-2.5">
                <span class="badge-ready hidden shadow-sm sm:inline-flex">
                    <svg class="h-3.5 w-3.5 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                    </svg>
                    Only what's true about you
                </span>

                <button
                    id="builder-theme-toggle"
                    type="button"
                    x-data="{
                        theme: document.documentElement.dataset.theme || 'light',
                        init() {
                            window.addEventListener('storage', (e) => {
                                if (e.key === 'builder-theme' && (e.newValue === 'dark' || e.newValue === 'light')) {
                                    this.apply(e.newValue, false);
                                }
                            });
                        },
                        apply(next, persist = true) {
                            this.theme = next;
                            document.documentElement.dataset.theme = next;
                            document.documentElement.style.colorScheme = next;
                            if (persist) {
                                try {
                                    localStorage.setItem('builder-theme', next);
                                } catch (e) {}
                            }
                        },
                        toggle() {
                            this.apply(this.theme === 'dark' ? 'light' : 'dark', true);
                        }
                    }"
                    @click="toggle()"
                    :title="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                    :aria-label="theme === 'dark' ? 'Switch to light mode' : 'Switch to dark mode'"
                    :aria-pressed="theme === 'dark'"
                    class="builder-surface flex h-10 w-10 shrink-0 items-center justify-center rounded-full border text-[var(--primary-text)] shadow-sm transition hover:bg-[var(--surface-2)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                >
                    <svg x-show="theme !== 'dark'" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <path d="M21 12.79A9 9 0 1111.21 3 7 7 0 0021 12.79z" />
                    </svg>
                    <svg x-show="theme === 'dark'" x-cloak class="h-5 w-5 text-[var(--highlight)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                        <circle cx="12" cy="12" r="4" />
                        <path d="M12 2v2" />
                        <path d="M12 20v2" />
                        <path d="m4.93 4.93 1.41 1.41" />
                        <path d="m17.66 17.66 1.41 1.41" />
                        <path d="M2 12h2" />
                        <path d="M20 12h2" />
                        <path d="m6.34 17.66-1.41 1.41" />
                        <path d="m19.07 4.93-1.41 1.41" />
                    </svg>
                </button>

                @guest
                    <nav aria-label="Account" class="flex items-center gap-1.5 sm:gap-2">
                        <a
                            href="{{ route('login') }}"
                            class="btn-quiet min-h-[38px] whitespace-nowrap px-3 py-1.5 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                        >
                            Log in
                        </a>
                        <a
                            href="{{ route('register') }}"
                            class="btn-primary !min-h-[38px] whitespace-nowrap !px-4 !py-1.5 !text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                        >
                            Register
                        </a>
                    </nav>
                @endguest

                @auth
                    @php
                        $headerUser = auth()->user();
                        $headerInitials = collect(preg_split('/\s+/', trim((string) $headerUser->name)))
                            ->filter()
                            ->take(2)
                            ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))
                            ->implode('') ?: 'U';
                    @endphp
                    <nav aria-label="Account" class="flex flex-wrap items-center justify-end gap-1.5 sm:gap-2">
                        <a
                            href="{{ route('dashboard') }}"
                            class="btn-quiet min-h-[38px] whitespace-nowrap px-3 py-1.5 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                        >
                            Dashboard
                        </a>
                        <span class="builder-surface-2 inline-flex items-center gap-2 rounded-full border py-1 pl-1 pr-3" title="{{ $headerUser->name }}">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--highlight)] font-['Bricolage_Grotesque'] text-xs font-extrabold text-[var(--highlight-text)]" aria-hidden="true">
                                {{ $headerInitials }}
                            </span>
                            <span class="max-w-[110px] truncate text-[13px] font-semibold text-[var(--text)]">{{ $headerUser->name }}</span>
                        </span>
                        <form method="POST" action="{{ route('logout') }}" class="inline">
                            @csrf
                            <button
                                type="submit"
                                class="btn-secondary !min-h-[38px] whitespace-nowrap !px-3.5 !py-1.5 !text-[13px] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                            >
                                Log out
                            </button>
                        </form>
                    </nav>
                @endauth
            </div>
        </div>

        @if ($showStepper)
            <x-layout.stepper :current="$step" :project="$project" />
        @endif
    </header>

    <main class="relative z-10 step-enter {{ $fullWidth ? 'w-full px-4 py-6 lg:px-6' : 'mx-auto w-full max-w-[1200px] px-4 py-7 lg:px-6 lg:py-9' }}">
        @if (session('status'))
            <div
                x-data="{ open: true }"
                x-show="open"
                role="status"
                aria-live="polite"
                class="builder-alert-success mb-6 flex items-center justify-between gap-3 rounded-[20px] px-5 py-3.5 text-sm font-semibold"
            >
                <div class="flex items-center gap-2.5">
                    <svg class="h-4 w-4 shrink-0 text-[var(--primary-text)]" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M10 18a8 8 0 100-16 8 8 0 000 16zm3.857-9.809a.75.75 0 00-1.214-.882l-3.483 4.79-1.88-1.88a.75.75 0 10-1.06 1.061l2.5 2.5a.75.75 0 001.137-.089l4-5.5z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ session('status') }}</span>
                </div>
                <button
                    type="button"
                    @click="open = false"
                    aria-label="Dismiss message"
                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full transition hover:bg-black/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
                    </svg>
                </button>
            </div>
        @endif

        @if (session('error'))
            <div
                x-data="{ open: true }"
                x-show="open"
                role="alert"
                aria-live="assertive"
                class="builder-alert-danger mb-6 flex items-center justify-between gap-3 rounded-[20px] px-5 py-3.5 text-sm font-semibold"
            >
                <div class="flex items-center gap-2.5">
                    <svg class="h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                    </svg>
                    <span>{{ session('error') }}</span>
                </div>
                <button
                    type="button"
                    @click="open = false"
                    aria-label="Dismiss error"
                    class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full transition hover:bg-black/10 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--danger)]"
                >
                    <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                        <path d="M6.28 5.22a.75.75 0 00-1.06 1.06L8.94 10l-3.72 3.72a.75.75 0 101.06 1.06L10 11.06l3.72 3.72a.75.75 0 101.06-1.06L11.06 10l3.72-3.72a.75.75 0 00-1.06-1.06L10 8.94 6.28 5.22z" />
                    </svg>
                </button>
            </div>
        @endif

        {{ $slot }}
    </main>
</body>
</html>
