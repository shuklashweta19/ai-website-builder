<!DOCTYPE html>
<html lang="en">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>Launch Poster — {{ $details['business_name'] }}</title>

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@600;700&family=Nunito+Sans:wght@400;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])

    <style>
        @media print {
            @page {
                size: auto;
                margin: 12mm;
            }
            .no-print {
                display: none !important;
            }
            body {
                background: #FFFFFF !important;
            }
        }
    </style>
</head>
<body class="min-h-screen bg-fm-bg font-sans text-fm-text antialiased">
    {{-- Screen-only toolbar --}}
    <div class="no-print border-b border-fm-primary/10 bg-white px-5 py-3">
        <div class="mx-auto flex max-w-2xl items-center justify-between gap-3">
            <a href="{{ route('projects.published', $project->token) }}" class="text-xs font-semibold text-fm-muted hover:text-fm-text">
                ← Back to Launch Kit
            </a>
            <button
                type="button"
                onclick="window.print()"
                class="min-h-[40px] rounded-xl bg-fm-primary px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-fm-primary/90"
            >
                Print / Save as PDF
            </button>
        </div>
    </div>

    {{-- Printable Fresh Minimal Poster --}}
    <main class="mx-auto my-8 max-w-xl px-4 print:my-0 print:max-w-none">
        <section class="rounded-[24px] border-2 border-fm-primary/20 bg-white p-8 text-center shadow-sm sm:p-12 print:border print:shadow-none">
            @if (!empty($details['city']))
                <span class="inline-block rounded-full bg-fm-primary-soft px-4 py-1 text-xs font-bold uppercase tracking-wider text-fm-primary">
                    {{ $details['city'] }}
                </span>
            @endif

            <h1 class="mt-4 font-serif text-4xl font-bold text-fm-text sm:text-5xl">
                {{ $details['business_name'] }}
            </h1>

            @if (!empty($details['tagline']))
                <p class="mt-3 text-base text-fm-muted">{{ $details['tagline'] }}</p>
            @endif

            <div class="mx-auto my-8 inline-block rounded-[24px] border border-fm-primary/20 bg-fm-bg p-6">
                {!! $qrSvg !!}
            </div>

            <p class="text-xs font-bold uppercase tracking-widest text-fm-primary">Scan to visit our website</p>
            <p class="mt-1.5 break-all text-sm font-bold text-fm-text">{{ $publicUrl }}</p>

            @if (!empty($details['hours']) || !empty($details['address']) || !empty($details['phone']))
                <div class="mt-8 space-y-2 border-t border-fm-text/10 pt-6 text-xs text-fm-muted">
                    @if (!empty($details['hours']))
                        <p><strong class="text-fm-text">Hours:</strong> {{ $details['hours'] }}</p>
                    @endif
                    @if (!empty($details['address']))
                        <p><strong class="text-fm-text">Location:</strong> {{ $details['address'] }}</p>
                    @endif
                    @if (!empty($details['phone']))
                        <p><strong class="text-fm-text">Call:</strong> {{ $details['phone'] }}</p>
                    @endif
                </div>
            @endif
        </section>
    </main>
</body>
</html>
