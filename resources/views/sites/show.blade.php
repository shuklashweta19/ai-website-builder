@php
    $sectionsByType = $sections->keyBy('type');
    $navbar = $sectionsByType->get('navbar')?->content_json ?? [];
    $contact = $sectionsByType->get('contact')?->content_json ?? [];
    $phone = $contact['phone'] ?? null;
    $hero = $sectionsByType->get('hero')?->content_json ?? [];
    $heroImageId = $hero['hero_source_id'] ?? null;
    $hasHeroPhoto = $heroImageId && $imagesById->has($heroImageId);
    $mediaUrl = fn (int $sourceId): string => ($isPreview ?? false)
        ? route('projects.sources.preview', [$project->token, $sourceId])
        : route('sites.media', [$site->slug, $sourceId]);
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
    <link href="https://fonts.googleapis.com/css2?family=Cormorant+Garamond:wght@500;600;700&family=Nunito+Sans:wght@400;500;600;700&display=swap" rel="stylesheet">

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-fm-bg font-sans text-fm-text antialiased" x-data="{ lightboxUrl: null, lightboxAlt: '' }">
    @if ($trustMode)
        <div class="bg-fm-text px-4 py-2 text-center text-xs text-white">
            <span class="font-bold">Trust Receipts View:</span>
            <span class="ml-2 inline-block rounded bg-emerald-500/30 px-2 py-0.5 text-emerald-200">Green = Verified fact</span>
            <span class="ml-1.5 inline-block rounded bg-amber-500/30 px-2 py-0.5 text-amber-200">Amber = Wording</span>
            <span class="ml-1.5 inline-block rounded bg-rose-500/40 px-2 py-0.5 text-rose-200">Red = Unsupported claim</span>
        </div>
    @endif

    {{-- Sticky Navbar --}}
    @if ($sectionsByType->has('navbar'))
        <header class="sticky top-0 z-30 border-b border-fm-primary/10 bg-fm-surface/90 backdrop-blur">
            <div class="mx-auto flex max-w-6xl items-center justify-between gap-4 px-5 py-4 sm:px-8">
                <a href="#top" class="font-serif text-2xl font-bold tracking-tight text-fm-primary">
                    {{ $navbar['brand_name'] ?? $project->business_name }}
                </a>

                <nav aria-label="Site navigation" class="hidden items-center gap-6 text-sm font-semibold text-fm-muted md:flex">
                    @foreach (($navbar['links'] ?? []) as $link)
                        @if ($sectionsByType->has(ltrim($link['anchor'] ?? '', '#')))
                            <a href="{{ $link['anchor'] }}" class="transition hover:text-fm-primary">{{ $link['label'] }}</a>
                        @endif
                    @endforeach
                </nav>

                @if (!empty($navbar['cta_label']) && !empty($navbar['cta_href']))
                    <a href="{{ $navbar['cta_href'] }}" class="inline-flex min-h-[42px] items-center rounded-full bg-fm-primary px-5 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-fm-primary/90">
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
                $bandBg = match ($bandIndex % 3) {
                    0 => 'bg-fm-bg',
                    1 => 'bg-white',
                    default => 'bg-fm-primary-soft/35',
                };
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
                <section class="relative overflow-hidden py-20 sm:py-24 {{ $hasHeroPhoto ? 'bg-fm-surface' : 'bg-gradient-to-br from-fm-primary-soft/80 via-fm-bg to-fm-accent/25' }}">
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        @if ($hasHeroPhoto)
                            <div class="grid items-center gap-10 lg:grid-cols-12">
                                <div class="space-y-5 lg:col-span-6">
                                    @if ($project->city)
                                        <span class="inline-block rounded-full bg-fm-accent/35 px-3.5 py-1 text-xs font-bold text-fm-text">{{ $project->city }}</span>
                                    @endif
                                    <h1 class="font-serif text-4xl font-bold leading-tight text-fm-text sm:text-5xl">
                                        {{ $heroHeadline }}
                                    </h1>
                                    @if ($showHeroTagline)
                                        <p class="text-lg text-fm-muted">{{ $heroTagline }}</p>
                                    @endif
                                    @if ($heroSentences !== [])
                                        <p class="space-x-1 text-base leading-relaxed text-fm-text/90">
                                            @foreach ($heroSentences as $s)
                                                <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                            @endforeach
                                        </p>
                                    @endif
                                    @if (!empty($content['cta_label']) && !empty($content['cta_href']))
                                        <div class="pt-2">
                                            <a href="{{ $content['cta_href'] }}" class="inline-flex min-h-[48px] items-center rounded-full bg-fm-primary px-7 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-fm-primary/90">
                                                {{ $content['cta_label'] }}
                                            </a>
                                        </div>
                                    @endif
                                </div>
                                <div class="lg:col-span-6">
                                    <img
                                        src="{{ $mediaUrl((int) $heroImageId) }}"
                                        alt="{{ $businessDisplayName }}"
                                        class="max-h-[420px] w-full rounded-[24px] object-cover shadow-md"
                                    >
                                </div>
                            </div>
                        @else
                            <div class="mx-auto max-w-3xl space-y-5 text-center">
                                @if ($project->city)
                                    <span class="inline-block rounded-full bg-white/90 px-4 py-1 text-xs font-bold text-fm-primary shadow-sm">{{ $project->city }}</span>
                                @endif
                                <h1 class="font-serif text-4xl font-bold leading-tight text-fm-text sm:text-6xl">
                                    {{ $heroHeadline }}
                                </h1>
                                @if ($showHeroTagline)
                                    <p class="text-lg text-fm-muted sm:text-xl">{{ $heroTagline }}</p>
                                @endif
                                @if ($heroSentences !== [])
                                    <p class="space-x-1 text-base leading-relaxed text-fm-text/90">
                                        @foreach ($heroSentences as $s)
                                            <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                        @endforeach
                                    </p>
                                @endif
                                @if (!empty($content['cta_label']) && !empty($content['cta_href']))
                                    <div class="pt-2">
                                        <a href="{{ $content['cta_href'] }}" class="inline-flex min-h-[48px] items-center rounded-full bg-fm-primary px-7 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-fm-primary/90">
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
                <section id="about" class="{{ $bandBg }} py-20 sm:py-24">
                    <div class="mx-auto grid max-w-6xl gap-8 px-5 sm:px-8 md:grid-cols-12 md:items-start">
                        <div class="md:col-span-4">
                            <p class="text-xs font-bold uppercase tracking-widest text-fm-primary">Story</p>
                            <h2 class="mt-2 font-serif text-3xl font-bold text-fm-text sm:text-4xl">
                                {{ $content['heading'] ?? 'About us' }}
                            </h2>
                        </div>
                        <div class="rounded-[24px] bg-white p-7 shadow-sm md:col-span-8 sm:p-9">
                            <p class="space-x-1 text-base leading-relaxed text-fm-text/90">
                                @foreach ($sentences as $s)
                                    <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                @endforeach
                            </p>
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'services')
                @php $bandIndex++; @endphp
                <section id="services" class="{{ $bandBg }} py-20 sm:py-24">
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        <div class="max-w-2xl">
                            <p class="text-xs font-bold uppercase tracking-widest text-fm-primary">What we offer</p>
                            <h2 class="mt-2 font-serif text-3xl font-bold text-fm-text sm:text-4xl">
                                {{ $content['heading'] ?? 'Services' }}
                            </h2>
                            @if ($sentences !== [])
                                <p class="mt-3 space-x-1 text-sm leading-relaxed text-fm-muted">
                                    @foreach ($sentences as $s)
                                        <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                    @endforeach
                                </p>
                            @endif
                        </div>

                        @if (!empty($content['items']))
                            <div class="mt-10 grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                                @foreach ($content['items'] as $item)
                                    <div class="rounded-[24px] border border-fm-primary/10 bg-white p-6 shadow-sm transition hover:border-fm-accent">
                                        <div class="flex items-start justify-between gap-2">
                                            <h3 class="font-serif text-xl font-bold text-fm-text">{{ $item['name'] ?? '' }}</h3>
                                            @if (!empty($item['price']))
                                                <span class="shrink-0 rounded-full bg-fm-primary-soft px-3 py-1 text-xs font-bold text-fm-primary">{{ $item['price'] }}</span>
                                            @endif
                                        </div>
                                        @if (!empty($item['description']))
                                            <p class="mt-2 text-sm text-fm-muted">{{ $item['description'] }}</p>
                                        @endif
                                    </div>
                                @endforeach
                            </div>
                        @endif
                    </div>
                </section>

            @elseif ($section->type === 'pricing')
                @php $bandIndex++; @endphp
                <section id="pricing" class="{{ $bandBg }} py-20 sm:py-24">
                    <div class="mx-auto max-w-4xl px-5 sm:px-8">
                        <p class="text-xs font-bold uppercase tracking-widest text-fm-primary">Menu &amp; Rates</p>
                        <h2 class="mt-2 font-serif text-3xl font-bold text-fm-text sm:text-4xl">
                            {{ $content['heading'] ?? 'Menu & Pricing' }}
                        </h2>
                        @if ($sentences !== [])
                            <p class="mt-3 space-x-1 text-sm text-fm-muted">
                                @foreach ($sentences as $s)
                                    <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                @endforeach
                            </p>
                        @endif

                        <div class="mt-8 divide-y divide-fm-text/10 rounded-[24px] border border-fm-primary/10 bg-white p-6 shadow-sm sm:p-8">
                            @foreach (($content['items'] ?? []) as $item)
                                <div class="flex items-start justify-between gap-4 py-4 first:pt-0 last:pb-0">
                                    <div>
                                        <p class="text-base font-bold text-fm-text">{{ $item['name'] ?? '' }}</p>
                                        @if (!empty($item['description']))
                                            <p class="mt-0.5 text-xs text-fm-muted">{{ $item['description'] }}</p>
                                        @endif
                                    </div>
                                    <span class="shrink-0 rounded-full bg-fm-primary-soft/60 px-3.5 py-1 text-sm font-bold text-fm-primary">
                                        {{ $item['price'] ?? '' }}
                                    </span>
                                </div>
                            @endforeach
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'gallery')
                @php $bandIndex++; @endphp
                <section id="gallery" class="{{ $bandBg }} py-20 sm:py-24">
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        <p class="text-xs font-bold uppercase tracking-widest text-fm-primary">Photos</p>
                        <h2 class="mt-2 font-serif text-3xl font-bold text-fm-text sm:text-4xl">
                            {{ $content['heading'] ?? 'Gallery' }}
                        </h2>
                        <div class="mt-8 grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
                            @foreach (($content['source_ids'] ?? []) as $imgId)
                                @if ($imagesById->has($imgId))
                                    @php $imgUrl = $mediaUrl((int) $imgId); @endphp
                                    <button
                                        type="button"
                                        @click="lightboxUrl = @js($imgUrl); lightboxAlt = @js($imagesById->get($imgId)->label)"
                                        class="overflow-hidden rounded-[24px] bg-white shadow-sm transition hover:opacity-95 focus-visible:outline focus-visible:outline-2 focus-visible:outline-fm-primary"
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
                <section id="hours_location" class="{{ $bandBg }} py-20 sm:py-24">
                    <div class="mx-auto max-w-6xl px-5 sm:px-8">
                        <div class="grid gap-6 rounded-[24px] border border-fm-primary/10 bg-white p-7 shadow-sm md:grid-cols-2 sm:p-10">
                            <div>
                                <p class="text-xs font-bold uppercase tracking-widest text-fm-primary">Visit</p>
                                <h2 class="mt-2 font-serif text-3xl font-bold text-fm-text">
                                    {{ $content['heading'] ?? 'Hours & Location' }}
                                </h2>
                                @if ($sentences !== [])
                                    <p class="mt-3 space-x-1 text-sm text-fm-muted">
                                        @foreach ($sentences as $s)
                                            <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                        @endforeach
                                    </p>
                                @endif
                            </div>

                            <div class="space-y-4 text-sm">
                                @if (!empty($content['hours']))
                                    <div>
                                        <p class="text-xs font-bold uppercase text-fm-muted">Hours</p>
                                        <p class="mt-1 font-semibold text-fm-text">{{ $content['hours'] }}</p>
                                    </div>
                                @endif
                                @if (!empty($content['address']))
                                    <div>
                                        <p class="text-xs font-bold uppercase text-fm-muted">Address</p>
                                        <p class="mt-1 font-semibold text-fm-text">{{ $content['address'] }}</p>
                                        <a
                                            href="https://www.google.com/maps/search/?api=1&query={{ urlencode($content['address']) }}"
                                            target="_blank"
                                            rel="noopener noreferrer"
                                            class="mt-3 inline-flex min-h-[40px] items-center rounded-full border border-fm-primary px-4 py-1.5 text-xs font-bold text-fm-primary transition hover:bg-fm-primary-soft/50"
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
                <section id="contact" class="{{ $bandBg }} py-20 sm:py-24">
                    <div class="mx-auto max-w-4xl px-5 text-center sm:px-8">
                        <p class="text-xs font-bold uppercase tracking-widest text-fm-primary">Get in touch</p>
                        <h2 class="mt-2 font-serif text-3xl font-bold text-fm-text sm:text-4xl">
                            {{ $content['heading'] ?? 'Contact' }}
                        </h2>
                        @if ($sentences !== [])
                            <p class="mt-3 space-x-1 text-sm text-fm-muted">
                                @foreach ($sentences as $s)
                                    <x-site.trust-sentence :sentence="$s" :usableFacts="$usableFacts" :trustMode="$trustMode" />
                                @endforeach
                            </p>
                        @endif

                        <div class="mt-8 grid gap-4 sm:grid-cols-2">
                            @if (!empty($content['phone']))
                                <a href="tel:{{ preg_replace('/\s+/', '', $content['phone']) }}" class="rounded-[24px] border border-fm-primary/15 bg-white p-5 shadow-sm transition hover:border-fm-primary">
                                    <p class="text-xs font-bold uppercase text-fm-muted">Phone</p>
                                    <p class="mt-1 text-base font-bold text-fm-primary">{{ $content['phone'] }}</p>
                                </a>
                            @endif
                            @if (!empty($content['whatsapp']))
                                <a href="https://wa.me/{{ preg_replace('/\D+/', '', $content['whatsapp']) }}" target="_blank" rel="noopener noreferrer" class="rounded-[24px] border border-fm-primary/15 bg-white p-5 shadow-sm transition hover:border-fm-primary">
                                    <p class="text-xs font-bold uppercase text-fm-muted">WhatsApp</p>
                                    <p class="mt-1 text-base font-bold text-fm-primary">{{ $content['whatsapp'] }}</p>
                                </a>
                            @endif
                            @if (!empty($content['email']))
                                <a href="mailto:{{ $content['email'] }}" class="rounded-[24px] border border-fm-primary/15 bg-white p-5 shadow-sm transition hover:border-fm-primary">
                                    <p class="text-xs font-bold uppercase text-fm-muted">Email</p>
                                    <p class="mt-1 text-base font-bold text-fm-primary">{{ $content['email'] }}</p>
                                </a>
                            @endif
                            @if (!empty($content['instagram']) || !empty($content['facebook']) || !empty($content['website']))
                                <div class="flex flex-wrap items-center justify-center gap-3 rounded-[24px] border border-fm-primary/15 bg-white p-5 shadow-sm">
                                    @if (!empty($content['website']))
                                        <a href="{{ $content['website'] }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-fm-bg px-4 py-1.5 text-xs font-bold text-fm-primary">Website</a>
                                    @endif
                                    @if (!empty($content['instagram']))
                                        <a href="{{ $content['instagram'] }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-fm-accent/25 px-4 py-1.5 text-xs font-bold text-fm-text">Instagram</a>
                                    @endif
                                    @if (!empty($content['facebook']))
                                        <a href="{{ $content['facebook'] }}" target="_blank" rel="noopener noreferrer" class="rounded-full bg-fm-primary-soft/60 px-4 py-1.5 text-xs font-bold text-fm-primary">Facebook</a>
                                    @endif
                                </div>
                            @endif
                        </div>
                    </div>
                </section>

            @elseif ($section->type === 'testimonials')
                @php $bandIndex++; @endphp
                <section id="testimonials" class="{{ $bandBg }} py-20 sm:py-24">
                    <div class="mx-auto max-w-5xl px-5 sm:px-8">
                        <h2 class="font-serif text-3xl font-bold text-fm-text sm:text-4xl">
                            {{ $content['heading'] ?? 'Customer words' }}
                        </h2>
                        <div class="mt-8 grid gap-5 md:grid-cols-2">
                            @foreach (($content['items'] ?? []) as $t)
                                <blockquote class="rounded-[24px] bg-white p-6 text-sm italic text-fm-text shadow-sm">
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
    <footer class="border-t border-fm-primary/10 bg-white py-10 text-center text-xs text-fm-muted">
        <p class="font-serif text-lg font-bold text-fm-text">{{ $footerName }}</p>
        <p class="mt-1">Last updated {{ $footerUpdated }}</p>
    </footer>

    {{-- Floating Call button on mobile --}}
    @if ($phone)
        <a
            href="tel:{{ preg_replace('/\s+/', '', $phone) }}"
            class="fixed bottom-5 right-5 z-40 inline-flex min-h-[48px] items-center gap-2 rounded-full bg-fm-primary px-5 py-3 text-sm font-bold text-white shadow-lg ring-4 ring-fm-accent/40 md:hidden"
        >
            Call now
        </a>
    @endif

    {{-- Lightbox Modal --}}
    <div
        x-show="lightboxUrl"
        x-cloak
        @click.self="lightboxUrl = null"
        @keydown.escape.window="lightboxUrl = null"
        class="fixed inset-0 z-50 flex items-center justify-center bg-black/75 p-4"
    >
        <div class="relative max-w-3xl">
            <button type="button" @click="lightboxUrl = null" class="absolute -top-10 right-0 rounded-full bg-white/90 px-3 py-1 text-xs font-bold text-fm-text">Close</button>
            <img :src="lightboxUrl" :alt="lightboxAlt" class="max-h-[82vh] rounded-[24px] object-contain">
        </div>
    </div>
</body>
</html>
