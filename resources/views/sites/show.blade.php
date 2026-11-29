@php
    $activeThemeKey = $themeKey ?? $site->theme ?? config('themes.default', 'fresh-minimal');
    $preset = config("themes.presets.{$activeThemeKey}") ?? config('themes.presets.fresh-minimal');
    $lightColors = $preset['colors'];
    $darkColors = $preset['dark_colors'] ?? $lightColors;
    $isPresetDark = (bool) ($preset['dark_mode'] ?? false);
    $isDark = $isPresetDark || (bool) ($previewDark ?? $site->dark_mode ?? false);
    $colors = $isDark ? $darkColors : $lightColors;
    $bands = $colors['bands'];

    $sectionsByType = $sections->keyBy('type');
    $navbar = $sectionsByType->get('navbar')?->content_json ?? [];
    $contact = $sectionsByType->get('contact')?->content_json ?? [];
    $phone = $contact['phone'] ?? null;
    $hero = $sectionsByType->get('hero')?->content_json ?? [];
    $heroImageId = $hero['hero_source_id'] ?? null;
    $hasHeroPhoto = $heroImageId && $imagesById->has($heroImageId);
    $isExport = (bool) ($isExport ?? false);
    $exportImagePaths = is_array($exportImagePaths ?? null) ? $exportImagePaths : [];
    $mediaUrl = function (int $sourceId) use ($isExport, $exportImagePaths, $isPreview, $project, $site): string {
        if ($isExport && isset($exportImagePaths[$sourceId])) {
            return $exportImagePaths[$sourceId];
        }

        return ($isPreview ?? false)
            ? route('projects.sources.preview', [$project->token, $sourceId])
            : route('sites.media', [$site->slug, $sourceId]);
    };
    $businessDisplayName = $navbar['brand_name'] ?? $hero['headline'] ?? $project->business_name;
    $metaDescription = $hero['tagline'] ?? '';
@endphp

<!DOCTYPE html>
<html lang="en" class="scroll-smooth">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $businessDisplayName }}</title>
    @if (!empty($metaDescription))
        <meta name="description" content="{{ $metaDescription }}">
    @endif

    <link rel="preconnect" href="https://fonts.googleapis.com">
    <link rel="preconnect" href="https://fonts.gstatic.com" crossorigin>
    <link href="https://fonts.googleapis.com/css2?family={{ $preset['google_fonts'] }}&display=swap" rel="stylesheet">

    @if ($isExport)
        <style>{!! $inlinedCss ?? '' !!}</style>
    @else
        @vite(['resources/css/app.css', 'resources/js/app.js'])
    @endif

    <style>
        .site-theme {
            color-scheme: {{ $isDark ? 'dark' : 'light' }};
            --site-bg: {{ $lightColors['bg'] }};
            --site-surface: {{ $lightColors['surface'] }};
            --site-text: {{ $lightColors['text'] }};
            --site-muted: {{ $lightColors['muted'] }};
            --site-primary: {{ $lightColors['primary'] }};
            --site-primary-soft: {{ $lightColors['primary_soft'] }};
            --site-accent: {{ $lightColors['accent'] }};
            --site-cta-text: {{ $lightColors['cta_text'] }};
            --site-accent-text: {{ $lightColors['accent_text'] }};
            --site-border: {{ $lightColors['border'] }};
            --site-radius: {{ $preset['radius'] }};
            --site-btn-radius: {{ $preset['button_radius'] }};
            --site-font-heading: {!! $preset['heading_font'] !!};
            --site-font-body: {!! $preset['body_font'] !!};
            --site-heading-weight: {{ $preset['heading_weight'] }};
            --site-heading-transform: {{ $preset['heading_transform'] }};
            background-color: var(--site-bg);
            color: var(--site-text);
            font-family: var(--site-font-body);
            font-weight: 400;
            font-size: 16px;
            line-height: 1.6;
        }
        .site-theme[data-site-dark="true"] {
            color-scheme: dark;
            --site-bg: {{ $darkColors['bg'] }};
            --site-surface: {{ $darkColors['surface'] }};
            --site-text: {{ $darkColors['text'] }};
            --site-muted: {{ $darkColors['muted'] }};
            --site-primary: {{ $darkColors['primary'] }};
            --site-primary-soft: {{ $darkColors['primary_soft'] }};
            --site-accent: {{ $darkColors['accent'] }};
            --site-cta-text: {{ $darkColors['cta_text'] }};
            --site-accent-text: {{ $darkColors['accent_text'] }};
            --site-border: {{ $darkColors['border'] }};
        }
        .site-theme h1,
        .site-theme h2,
        .site-theme h3 {
            font-family: var(--site-font-heading);
            font-weight: var(--site-heading-weight);
            text-transform: var(--site-heading-transform);
            color: var(--site-text);
        }
        .site-theme .site-card {
            background-color: var(--site-surface);
            border: 1px solid var(--site-border);
            border-radius: var(--site-radius);
        }
        .site-theme .site-btn {
            background-color: var(--site-primary);
            color: var(--site-cta-text);
            border-radius: var(--site-btn-radius);
            font-weight: 700;
        }
        .site-theme .site-btn-outline {
            border: 1.5px solid var(--site-primary);
            color: var(--site-primary);
            border-radius: var(--site-btn-radius);
            font-weight: 700;
        }
        .site-theme .site-pill {
            background-color: var(--site-primary-soft);
            color: {{ $isDark ? ($isPresetDark ? '#FACC15' : $colors['text']) : $colors['text'] }};
            border-radius: var(--site-btn-radius);
        }
        .site-theme .site-accent-pill {
            background-color: var(--site-accent);
            color: var(--site-accent-text);
            border-radius: var(--site-btn-radius);
        }
    </style>
</head>
<body class="site-theme min-h-screen antialiased" data-theme="{{ $activeThemeKey }}" data-site-dark="{{ $isDark ? 'true' : 'false' }}" @if (! $isExport) x-data="{ lightboxUrl: null, lightboxAlt: '' }" @endif>
    @if ($trustMode)
        <div class="bg-[#1E1B4B] px-4 py-2 text-center text-xs text-white">
            <span class="font-bold">Trust Receipts View:</span>
            <span class="ml-2 inline-block rounded bg-emerald-500/30 px-2 py-0.5 text-emerald-200">Green = Verified fact</span>
            <span class="ml-1.5 inline-block rounded bg-amber-500/30 px-2 py-0.5 text-amber-200">Amber = Wording</span>
            <span class="ml-1.5 inline-block rounded bg-rose-500/40 px-2 py-0.5 text-rose-200">Red = Unsupported claim</span>
        </div>
    @endif

    {{-- Sticky Navbar --}}
    @if ($sectionsByType->has('navbar'))
        <header style="background-color: {{ $colors['surface'] }}; border-color: {{ $colors['border'] }};" class="sticky top-0 z-30 border-b backdrop-blur">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-4 sm:px-8">
                <a href="#top" style="font-family: var(--site-font-heading); font-weight: var(--site-heading-weight); color: var(--site-primary); text-transform: var(--site-heading-transform);" class="text-2xl tracking-tight">
                    {{ $navbar['brand_name'] ?? $project->business_name }}
                </a>

                <nav aria-label="Site navigation" style="color: var(--site-muted);" class="hidden items-center gap-6 text-sm font-semibold md:flex">
                    @foreach (($navbar['links'] ?? []) as $link)
                        @if ($sectionsByType->has(ltrim($link['anchor'] ?? '', '#')))
                            <a href="{{ $link['anchor'] }}" class="transition hover:opacity-80">{{ $link['label'] }}</a>
                        @endif
                    @endforeach
                </nav>

                @if (!empty($navbar['cta_label']) && !empty($navbar['cta_href']))
                    <a href="{{ $navbar['cta_href'] }}" class="site-btn inline-flex min-h-[42px] items-center px-5 py-2 text-xs shadow-sm transition hover:opacity-90">
                        {{ $navbar['cta_label'] }}
                    </a>
                @endif
            </div>
        </header>
    @endif

    <main id="top">
        @php $bandIndex = 0; @endphp
        @foreach ($sections as $section)
            @php
                $content = is_array($section->content_json) ? $section->content_json : [];
                $sentences = is_array($content['sentences'] ?? null) ? $content['sentences'] : [];
                $bandColor = $bands[$bandIndex % count($bands)];
            @endphp

            @if ($section->type === 'hero')
                @php
                    $bandIndex++;
                    $normalizeHeroCopy = static function (string $value): string {
                        $clean = strtolower(trim($value));
                        $clean = preg_replace('/\s+/', ' ', $clean) ?? $clean;

                        return rtrim($clean, ".!? \t\n\r");
                    };
                    $heroHeadline = trim((string) ($content['headline'] ?? $project->business_name));
                    $heroTagline = trim((string) ($content['tagline'] ?? ''));
                    $normHeadline = $normalizeHeroCopy($heroHeadline);
                    $normTagline = $normalizeHeroCopy($heroTagline);
                    $showHeroTagline = $heroTagline !== '' && $normTagline !== $normHeadline;

                    $seenHeroCopy = array_filter([$normHeadline, $showHeroTagline ? $normTagline : '']);
                    $heroSentences = [];
                    foreach ($sentences as $s) {
                        $text = is_array($s) ? trim((string) ($s['text'] ?? '')) : trim((string) $s);
                        if ($text === '') {
                            continue;
                        }
                        $normText = $normalizeHeroCopy($text);
                        if (in_array($normText, $seenHeroCopy, true)) {
                            continue;
                        }
                        $seenHeroCopy[] = $normText;
                        $heroSentences[] = $s;
                    }
                @endphp
                <section
                    class="relative overflow-hidden py-20 sm:py-24"
                    style="background: {{ $hasHeroPhoto ? $colors['surface'] : "linear-gradient(145deg, {$colors['primary_soft']} 0%, {$colors['bg']} 60%, {$colors['accent']}22 100%)" }};"
                >
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        @if ($hasHeroPhoto)
                            <div class="grid items-center gap-10 lg:grid-cols-12">
                                <div class="space-y-5 lg:col-span-6">
                                    @if ($project->city)
                                        <span class="site-accent-pill inline-block px-3.5 py-1 text-xs font-bold">{{ $project->city }}</span>
                                    @endif
                                    <h1 class="text-4xl leading-tight sm:text-5xl">
                                        {{ $heroHeadline }}
                                    </h1>
                                    @if ($showHeroTagline)
                                        <p style="color: var(--site-muted);" class="text-lg">{{ $heroTagline }}</p>
                                    @endif
                                    @if ($heroSentences !== [])
                                        <p class="space-x-1 text-base leading-relaxed">
                                            @foreach ($heroSentences as $s)
                                                <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                            @endforeach
                                        </p>
                                    @endif
                                    @if (!empty($content['cta_label']) && !empty($content['cta_href']))
                                        <div class="pt-2">
                                            <a href="{{ $content['cta_href'] }}" class="site-btn inline-flex min-h-[48px] items-center px-7 py-3 text-sm shadow-sm transition hover:opacity-90">
                                                {{ $content['cta_label'] }}
                                            </a>
                                        </div>
                                    @endif
                                </div>
                                <div class="lg:col-span-6">
                                    <img
                                        src="{{ $mediaUrl((int) $heroImageId) }}"
                                        alt="{{ $businessDisplayName }}"
                                        style="border-radius: var(--site-radius);"
                                        class="max-h-[420px] w-full object-cover shadow-md"
                                    >
                                </div>
                            </div>
                        @else
                            <div class="mx-auto max-w-3xl space-y-5 text-center">
                                @if ($project->city)
                                    <span class="site-pill inline-block px-4 py-1 text-xs font-bold shadow-sm">{{ $project->city }}</span>
                                @endif
                                <h1 class="text-4xl leading-tight sm:text-6xl">
                                    {{ $heroHeadline }}
                                </h1>
                                @if ($showHeroTagline)
                                    <p style="color: var(--site-muted);" class="text-lg sm:text-xl">{{ $heroTagline }}</p>
                                @endif
                                @if ($heroSentences !== [])
                                    <p class="space-x-1 text-base leading-relaxed">
                                        @foreach ($heroSentences as $s)
                                            <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                        @endforeach
                                    </p>
                                @endif
                                @if (!empty($content['cta_label']) && !empty($content['cta_href']))
                                    <div class="pt-2">
                                        <a href="{{ $content['cta_href'] }}" class="site-btn inline-flex min-h-[48px] items-center px-7 py-3 text-sm shadow-sm transition hover:opacity-90">
                                            {{ $content['cta_label'] }}
                                        </a>
                                    </div>
                                @endif
                            </div>
                        @endif
                    </div>
                </section>

            @elseif ($section->type === 'about')
                @php $bandIndex++; @endphp
                <section id="about" style="background-color: {{ $bandColor }};" class="py-20 sm:py-24">
                    <div class="mx-auto grid max-w-6xl gap-8 px-5 sm:px-8 md:grid-cols-12 md:items-start">
                        <div class="md:col-span-4">
                            <p style="color: var(--site-primary);" class="text-xs font-bold uppercase tracking-widest">Story</p>
                            <h2 class="mt-2 text-3xl sm:text-4xl">
                                {{ $content['heading'] ?? 'About us' }}
                            </h2>
                        </div>
                        <div class="site-card p-7 shadow-sm md:col-span-8 sm:p-9">
                            <p class="space-x-1 text-base leading-relaxed">
                                @foreach ($sentences as $s)
                                    <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                @endforeach
                            </p>
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'services')
                @php $bandIndex++; @endphp
                <section id="services" style="background-color: {{ $bandColor }};" class="py-20 sm:py-24">
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        <div class="max-w-2xl">
                            <p style="color: var(--site-primary);" class="text-xs font-bold uppercase tracking-widest">What we offer</p>
                            <h2 class="mt-2 text-3xl sm:text-4xl">
                                {{ $content['heading'] ?? 'Services' }}
                            </h2>
                            @if ($sentences !== [])
                                <p style="color: var(--site-muted);" class="mt-3 space-x-1 text-sm leading-relaxed">
                                    @foreach ($sentences as $s)
                                        <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                    @endforeach
                                </p>
                            @endif
                        </div>

                        @if (!empty($content['items']))
                            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($content['items'] as $item)
                                    <div class="site-card p-6 shadow-sm transition">
                                        <div class="flex items-start justify-between gap-2">
                                            <h3 class="text-xl">{{ $item['name'] ?? '' }}</h3>
                                            @if (!empty($item['price']))
                                                <span class="site-pill shrink-0 px-3 py-1 text-xs font-bold">{{ $item['price'] }}</span>
                                            @endif
                                        </div>
                                        @if (!empty($item['description']))
                                            <p style="color: var(--site-muted);" class="mt-2 text-sm">{{ $item['description'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>

            @elseif ($section->type === 'pricing')
                @php $bandIndex++; @endphp
                <section id="pricing" style="background-color: {{ $bandColor }};" class="py-20 sm:py-24">
                    <div class="mx-auto max-w-4xl px-5 sm:px-8">
                        <p style="color: var(--site-primary);" class="text-xs font-bold uppercase tracking-widest">Menu &amp; Rates</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl">
                            {{ $content['heading'] ?? 'Menu & Pricing' }}
                        </h2>
                        @if ($sentences !== [])
                            <p style="color: var(--site-muted);" class="mt-3 space-x-1 text-sm leading-relaxed">
                                @foreach ($sentences as $s)
                                    <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                @endforeach
                            </p>
                        @endif

                        <div style="border-color: var(--site-border);" class="site-card mt-8 divide-y p-6 shadow-sm sm:p-8">
                            @foreach (($content['items'] ?? []) as $item)
                                <div class="flex items-start justify-between gap-4 py-4 first:pt-0 last:pb-0">
                                    <div>
                                        <p class="text-base font-bold">{{ $item['name'] ?? '' }}</p>
                                        @if (!empty($item['description']))
                                            <p style="color: var(--site-muted);" class="mt-0.5 text-xs">{{ $item['description'] }}</p>
                                        @endif
                                    </div>
                                    <span class="site-pill shrink-0 px-3.5 py-1 text-sm font-bold">
                                        {{ $item['price'] ?? '' }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'gallery')
                @php $bandIndex++; @endphp
                <section id="gallery" style="background-color: {{ $bandColor }};" class="py-20 sm:py-24">
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        <p style="color: var(--site-primary);" class="text-xs font-bold uppercase tracking-widest">Photos</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl">
                            {{ $content['heading'] ?? 'Gallery' }}
                        </h2>
                        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (($content['source_ids'] ?? []) as $imgId)
                                @if ($imagesById->has($imgId))
                                    @php $imgUrl = $mediaUrl((int) $imgId); @endphp
                                    <button
                                        type="button"
                                        @if ($isExport)
                                            data-lightbox-src="{{ $imgUrl }}"
                                            data-lightbox-alt="{{ $imagesById->get($imgId)->label }}"
                                        @else
                                            @click="lightboxUrl = @js($imgUrl); lightboxAlt = @js($imagesById->get($imgId)->label)"
                                        @endif
                                        class="site-card overflow-hidden shadow-sm transition hover:opacity-95"
                                    >
                                        <img src="{{ $imgUrl }}" alt="{{ $imagesById->get($imgId)->label }}" class="h-64 w-full object-cover">
                                    </button>
                                @endif
                            @endforeach
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'hours_location')
                @php $bandIndex++; @endphp
                <section id="hours_location" style="background-color: {{ $bandColor }};" class="py-20 sm:py-24">
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        <div class="site-card grid gap-6 p-7 shadow-sm md:grid-cols-2 sm:p-10">
                            <div>
                                <p style="color: var(--site-primary);" class="text-xs font-bold uppercase tracking-widest">Visit</p>
                                <h2 class="mt-2 text-3xl">
                                    {{ $content['heading'] ?? 'Hours & Location' }}
                                </h2>
                                @if ($sentences !== [])
                                    <p style="color: var(--site-muted);" class="mt-3 space-x-1 text-sm">
                                        @foreach ($sentences as $s)
                                            <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                        @endforeach
                                    </p>
                                @endif
                            </div>

                            <div class="space-y-4 text-sm">
                                @if (!empty($content['hours']))
                                    <div>
                                        <p style="color: var(--site-muted);" class="text-xs font-bold uppercase">Hours</p>
                                        <p class="mt-1 font-semibold">{{ $content['hours'] }}</p>
                                    </div>
                                @endif
                                @if (!empty($content['address']))
                                    <div>
                                        <p style="color: var(--site-muted);" class="text-xs font-bold uppercase">Address</p>
                                        <p class="mt-1 font-semibold">{{ $content['address'] }}</p>
                                        <a
                                            href="https://www.google.com/maps/search/?api=1&query={{ urlencode($content['address']) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="site-btn-outline mt-3 inline-flex min-h-[40px] items-center px-4 py-1.5 text-xs transition hover:opacity-85"
                                        >
                                            Open in Maps →
                                        </a>
                                    </div>
                                @endif
                            </div>
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'contact')
                @php $bandIndex++; @endphp
                <section id="contact" style="background-color: {{ $bandColor }};" class="py-20 sm:py-24">
                    <div class="mx-auto max-w-4xl px-5 text-center sm:px-8">
                        <p style="color: var(--site-primary);" class="text-xs font-bold uppercase tracking-widest">Get in touch</p>
                        <h2 class="mt-2 text-3xl sm:text-4xl">
                            {{ $content['heading'] ?? 'Contact' }}
                        </h2>
                        @if ($sentences !== [])
                            <p style="color: var(--site-muted);" class="mt-3 space-x-1 text-sm">
                                @foreach ($sentences as $s)
                                    <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                @endforeach
                            </p>
                        @endif

                        <div class="mt-8 grid gap-4 sm:grid-cols-2">
                            @if (!empty($content['phone']))
                                <a href="tel:{{ preg_replace('/\s+/', '', $content['phone']) }}" class="site-card p-5 shadow-sm transition hover:opacity-95">
                                    <p style="color: var(--site-muted);" class="text-xs font-bold uppercase">Phone</p>
                                    <p style="color: var(--site-primary);" class="mt-1 text-base font-bold">{{ $content['phone'] }}</p>
                                </a>
                            @endif
                            @if (!empty($content['whatsapp']))
                                <a href="https://wa.me/{{ preg_replace('/\D+/', '', $content['whatsapp']) }}" target="_blank" rel="noopener noreferrer" class="site-card p-5 shadow-sm transition hover:opacity-95">
                                    <p style="color: var(--site-muted);" class="text-xs font-bold uppercase">WhatsApp</p>
                                    <p style="color: var(--site-primary);" class="mt-1 text-base font-bold">{{ $content['whatsapp'] }}</p>
                                </a>
                            @endif
                            @if (!empty($content['email']))
                                <a href="mailto:{{ $content['email'] }}" class="site-card p-5 shadow-sm transition hover:opacity-95">
                                    <p style="color: var(--site-muted);" class="text-xs font-bold uppercase">Email</p>
                                    <p style="color: var(--site-primary);" class="mt-1 text-base font-bold">{{ $content['email'] }}</p>
                                </a>
                            @endif
                            @if (!empty($content['instagram']) || !empty($content['facebook']) || !empty($content['website']))
                                <div class="site-card flex flex-wrap items-center justify-center gap-3 p-5 shadow-sm">
                                    @if (!empty($content['website']))
                                        <a href="{{ $content['website'] }}" target="_blank" rel="noopener noreferrer" class="site-pill px-4 py-1.5 text-xs font-bold">Website</a>
                                    @endif
                                    @if (!empty($content['instagram']))
                                        <a href="{{ $content['instagram'] }}" target="_blank" rel="noopener noreferrer" class="site-accent-pill px-4 py-1.5 text-xs font-bold">Instagram</a>
                                    @endif
                                    @if (!empty($content['facebook']))
                                        <a href="{{ $content['facebook'] }}" target="_blank" rel="noopener noreferrer" class="site-pill px-4 py-1.5 text-xs font-bold">Facebook</a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'testimonials')
                @php $bandIndex++; @endphp
                <section id="testimonials" style="background-color: {{ $bandColor }};" class="py-20 sm:py-24">
                    <div class="mx-auto max-w-5xl px-5 sm:px-8">
                        <h2 class="text-3xl sm:text-4xl">
                            {{ $content['heading'] ?? 'Customer words' }}
                        </h2>
                        <div class="mt-8 grid gap-5 md:grid-cols-2">
                            @foreach (($content['items'] ?? []) as $t)
                                <blockquote class="site-card p-6 text-sm italic shadow-sm">
                                    “{{ $t['quote'] ?? '' }}”
                                </blockquote>
                            @endforeach
                        </div>
                    </div>
                </section>
            @endif
        @endforeach
    </main>

    {{-- Footer --}}
    @php
        $footerSection = $sectionsByType->get('footer')?->content_json ?? [];
        $footerName = $footerSection['business_name'] ?? $businessDisplayName;
        $footerUpdated = $footerSection['last_updated'] ?? ($site->published_at?->format('M j, Y') ?? now()->format('M j, Y'));
    @endphp
    <footer style="background-color: var(--site-surface); border-color: var(--site-border); color: var(--site-muted);" class="border-t py-10 text-center text-xs">
        <p style="font-family: var(--site-font-heading); font-weight: var(--site-heading-weight); color: var(--site-text);" class="text-lg">{{ $footerName }}</p>
        <p class="mt-1">Last updated {{ $footerUpdated }}</p>
    </footer>

    {{-- Floating Call button on mobile --}}
    @if ($phone)
        <a
            href="tel:{{ preg_replace('/\s+/', '', $phone) }}"
            class="site-accent-pill fixed bottom-5 right-5 z-40 inline-flex min-h-[48px] items-center gap-2 px-5 py-3 text-sm font-bold shadow-lg ring-4 ring-white/80 transition hover:opacity-95 md:hidden"
        >
            Call now
        </a>
    @endif

    {{-- Lightbox Modal --}}
    @if ($isExport)
        <div
            id="site-lightbox"
            hidden
            style="display: none;"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
        >
            <div class="relative max-w-3xl">
                <button type="button" id="site-lightbox-close" class="absolute -top-10 right-0 rounded-full bg-white/90 px-3 py-1 text-xs font-bold text-[#1E1B4B]">Close</button>
                <img id="site-lightbox-img" src="" alt="" style="border-radius: var(--site-radius);" class="max-h-[82vh] object-contain">
            </div>
        </div>
        <script>
            (function () {
                var box = document.getElementById('site-lightbox');
                var img = document.getElementById('site-lightbox-img');
                var closeBtn = document.getElementById('site-lightbox-close');
                if (!box || !img) return;
                function close() {
                    box.hidden = true;
                    box.style.display = 'none';
                    img.removeAttribute('src');
                }
                document.querySelectorAll('[data-lightbox-src]').forEach(function (btn) {
                    btn.addEventListener('click', function () {
                        img.src = btn.getAttribute('data-lightbox-src') || '';
                        img.alt = btn.getAttribute('data-lightbox-alt') || '';
                        box.hidden = false;
                        box.style.display = 'flex';
                    });
                });
                if (closeBtn) closeBtn.addEventListener('click', close);
                box.addEventListener('click', function (e) { if (e.target === box) close(); });
                document.addEventListener('keydown', function (e) { if (e.key === 'Escape' && !box.hidden) close(); });
            })();
        </script>
    @else
        <div
            x-show="lightboxUrl"
            x-cloak
            @click.self="lightboxUrl = null"
            @keydown.escape.window="lightboxUrl = null"
            class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
        >
            <div class="relative max-w-3xl">
                <button type="button" @click="lightboxUrl = null" class="absolute -top-10 right-0 rounded-full bg-white/90 px-3 py-1 text-xs font-bold text-[#1E1B4B]">Close</button>
                <img :src="lightboxUrl" :alt="lightboxAlt" style="border-radius: var(--site-radius);" class="max-h-[82vh] object-contain">
            </div>
        </div>
    @endif
</body>
</html>
