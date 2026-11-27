<x-layout.page-shell title="Review facts" step="review" :project="$project">
    <div class="space-y-8 pb-24">
        <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-fm-primary">Step 3 · Review &amp; Conflict Resolution</p>
                <h1 class="mt-1 text-2xl font-bold text-fm-text sm:text-3xl">
                    Verify facts for {{ $project->business_name }}
                </h1>
                <p class="mt-1 text-sm text-fm-muted">
                    Choose the right business listing, confirm menu prices, resolve any conflicts, and fill in missing essentials.
                </p>
            </div>

            @if ($unextractedCount > 0)
                <form action="{{ route('projects.review.extract', $project->token) }}" method="POST">
                    @csrf
                    <button type="submit" class="min-h-[44px] rounded-xl border border-fm-primary bg-fm-primary-soft/50 px-4 py-2 text-xs font-bold text-fm-primary hover:bg-fm-primary-soft">
                        Extract facts from {{ $unextractedCount }} pending source(s)
                    </button>
                </form>
            @endif
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-xl border border-fm-danger/30 bg-rose-50 px-4 py-3 text-sm text-fm-danger">
                <ul class="list-disc pl-5 text-xs font-medium">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        @if ($project->status === 'ready_to_generate')
            <div role="status" class="rounded-xl border border-emerald-300 bg-emerald-50 px-5 py-4 text-sm text-emerald-900">
                <p class="font-bold">Facts confirmed and locked for generation.</p>
                <p class="mt-0.5 text-xs">All conflicts are resolved and unconfirmed menu rows remain excluded. Website generation will run in the next module.</p>
            </div>
        @endif

        {{-- (a) Business Candidate Picker --}}
        @if ($candidates->isNotEmpty())
            <section aria-labelledby="heading-candidates" class="space-y-3">
                <div class="flex items-center justify-between gap-2">
                    <div>
                        <h2 id="heading-candidates" class="text-lg font-bold text-fm-text">1. Which business is yours?</h2>
                        <p class="text-xs text-fm-muted">Select the matching public listing so we never mix details from a namesake business.</p>
                    </div>
                    @if ($readiness['needs_candidate_selection'])
                        <span class="rounded-full bg-amber-100 px-3 py-1 text-xs font-bold text-amber-900">Selection required</span>
                    @endif
                </div>

                <div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-3">
                    @foreach ($candidates as $candidate)
                        <x-data.candidate-card :candidate="$candidate" :project="$project" />
                    @endforeach
                </div>
            </section>
        @endif

        {{-- (b) Menu or Price-list Photo Confirmation --}}
        @if ($menuGroups->isNotEmpty())
            <section aria-labelledby="heading-menu" class="space-y-4">
                <div>
                    <h2 id="heading-menu" class="text-lg font-bold text-fm-text">Menu &amp; price-list confirmation</h2>
                    <p class="text-xs text-fm-muted">
                        Low-confidence rows are highlighted in amber. Tick <strong>Confirm</strong> on verified rows — unconfirmed items are never used on your website.
                    </p>
                </div>

                @foreach ($menuGroups as $group)
                    @php
                        $source = $group['source'];
                        $isImage = $source && $source->type === 'image' && $source->path;
                    @endphp
                    <div class="grid gap-5 rounded-xl border border-fm-text/15 bg-white p-5 shadow-sm lg:grid-cols-12">
                        <div class="lg:col-span-4">
                            <p class="mb-2 text-xs font-bold text-fm-text">{{ $source?->label ?? 'Uploaded file' }}</p>
                            @if ($isImage)
                                <img
                                    src="{{ route('projects.sources.preview', [$project->token, $source->id]) }}"
                                    alt="Uploaded menu or price list {{ $source->label }}"
                                    class="max-h-96 w-full rounded-xl border border-fm-text/10 object-contain bg-fm-bg"
                                >
                            @else
                                <div class="flex h-48 items-center justify-center rounded-xl border border-dashed border-fm-text/20 bg-fm-bg p-4 text-center text-xs text-fm-muted">
                                    <div>
                                        <p class="font-bold text-fm-primary uppercase">{{ $source?->type ?? 'Document' }}</p>
                                        <p class="mt-1">{{ $source?->label ?? 'Source file' }}</p>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <form action="{{ route('projects.review.menu-items', $project->token) }}" method="POST" class="space-y-3 lg:col-span-8">
                            @csrf
                            <div class="space-y-2.5">
                                @foreach ($group['items'] as $item)
                                    @php
                                        $lowConfidence = ($item->confidence ?? 1.0) < 0.80;
                                    @endphp
                                    <div class="rounded-xl border p-3 {{ $lowConfidence && !$item->confirmed ? 'border-fm-warning bg-amber-50/50' : 'border-fm-text/15 bg-fm-bg/40' }}">
                                        <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                            <div class="flex items-center gap-2">
                                                <label class="inline-flex items-center gap-2 text-xs font-bold text-fm-text cursor-pointer">
                                                    <input
                                                        type="checkbox"
                                                        name="items[{{ $item->id }}][confirmed]"
                                                        value="1"
                                                        @checked($item->confirmed)
                                                        class="h-4 w-4 rounded accent-fm-primary"
                                                    >
                                                    <span>Confirm item</span>
                                                </label>
                                                @if ($lowConfidence)
                                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[11px] font-bold text-amber-900">
                                                        Low confidence ({{ (int) round(($item->confidence ?? 0) * 100) }}%) — verify against photo
                                                    </span>
                                                @else
                                                    <span class="rounded-full bg-emerald-100 px-2 py-0.5 text-[11px] font-semibold text-emerald-800">
                                                        {{ (int) round(($item->confidence ?? 1) * 100) }}% confidence
                                                    </span>
                                                @endif
                                            </div>

                                            <label class="inline-flex items-center gap-1 text-xs font-semibold text-fm-danger cursor-pointer">
                                                <input type="checkbox" name="items[{{ $item->id }}][delete]" value="1" class="h-3.5 w-3.5 accent-fm-danger">
                                                <span>Delete</span>
                                            </label>
                                        </div>

                                        <div class="grid gap-2 sm:grid-cols-12">
                                            <div class="sm:col-span-5">
                                                <label for="menu-name-{{ $item->id }}" class="sr-only">Item name</label>
                                                <input
                                                    id="menu-name-{{ $item->id }}"
                                                    name="items[{{ $item->id }}][name]"
                                                    type="text"
                                                    required
                                                    value="{{ $item->name }}"
                                                    class="min-h-[38px] w-full rounded-lg border border-fm-text/20 bg-white px-2.5 py-1.5 text-sm text-fm-text"
                                                >
                                            </div>
                                            <div class="sm:col-span-3">
                                                <label for="menu-price-{{ $item->id }}" class="sr-only">Price</label>
                                                <input
                                                    id="menu-price-{{ $item->id }}"
                                                    name="items[{{ $item->id }}][price]"
                                                    type="text"
                                                    value="{{ $item->price }}"
                                                    placeholder="Price"
                                                    class="min-h-[38px] w-full rounded-lg border border-fm-text/20 bg-white px-2.5 py-1.5 text-sm text-fm-text"
                                                >
                                            </div>
                                            <div class="sm:col-span-4">
                                                <label for="menu-desc-{{ $item->id }}" class="sr-only">Description</label>
                                                <input
                                                    id="menu-desc-{{ $item->id }}"
                                                    name="items[{{ $item->id }}][description]"
                                                    type="text"
                                                    value="{{ $item->description }}"
                                                    placeholder="Description (optional)"
                                                    class="min-h-[38px] w-full rounded-lg border border-fm-text/20 bg-white px-2.5 py-1.5 text-sm text-fm-text"
                                                >
                                            </div>
                                        </div>
                                    </div>
                                @endforeach
                            </div>

                            <div class="flex justify-end pt-1">
                                <button type="submit" class="min-h-[42px] rounded-xl bg-fm-primary px-5 py-2 text-xs font-bold text-white hover:bg-fm-primary/90">
                                    Save menu confirmations
                                </button>
                            </div>
                        </form>
                    </div>
                @endforeach
            </section>
        @endif

        {{-- (c) Conflicting Facts & Live Fact Debate --}}
        @if ($conflicts !== [])
            <section aria-labelledby="heading-conflicts" class="space-y-4">
                <div>
                    <h2 id="heading-conflicts" class="text-lg font-bold text-fm-text">Resolve conflicting facts</h2>
                    <p class="text-xs text-fm-muted">
                        Multiple sources gave different values. Review the Live Fact Debate evidence scores and choose what to publish.
                    </p>
                </div>

                <div class="space-y-5">
                    @foreach ($conflicts as $conflict)
                        <x-data.conflict-group :conflict="$conflict" :project="$project" />
                    @endforeach
                </div>
            </section>
        @endif

        {{-- (d) All Facts Table + Add Custom Fact --}}
        <section aria-labelledby="heading-facts" class="space-y-4">
            <div class="flex flex-col justify-between gap-2 sm:flex-row sm:items-end">
                <div>
                    <h2 id="heading-facts" class="text-lg font-bold text-fm-text">All extracted &amp; confirmed facts ({{ $activeFacts->count() }})</h2>
                    <p class="text-xs text-fm-muted">Edit any value inline or reject inaccurate items (rejected values remain in audit history).</p>
                </div>
            </div>

            <x-data.fact-table :facts="$activeFacts" :project="$project" />

            <form action="{{ route('projects.review.facts.store', $project->token) }}" method="POST" class="rounded-xl border border-fm-text/10 bg-white p-4 shadow-sm">
                @csrf
                <p class="mb-2 text-xs font-bold text-fm-text">Add another verified fact</p>
                <div class="flex flex-col gap-2 sm:flex-row">
                    <label for="new-fact-field" class="sr-only">Fact field</label>
                    <select id="new-fact-field" name="field" class="min-h-[42px] rounded-xl border border-fm-text/20 bg-white px-3 py-2 text-sm text-fm-text">
                        @foreach (['phone', 'whatsapp', 'email', 'address', 'hours', 'about', 'tagline', 'service', 'website', 'instagram', 'facebook', 'testimonial'] as $fieldOpt)
                            <option value="{{ $fieldOpt }}">{{ ucfirst(str_replace('_', ' ', $fieldOpt)) }}</option>
                        @endforeach
                    </select>
                    <label for="new-fact-value" class="sr-only">Fact value</label>
                    <input
                        id="new-fact-value"
                        name="value"
                        type="text"
                        required
                        placeholder="Enter verified detail…"
                        class="min-h-[42px] flex-1 rounded-xl border border-fm-text/20 px-3 py-2 text-sm text-fm-text"
                    >
                    <button type="submit" class="min-h-[42px] rounded-xl bg-fm-primary px-4 py-2 text-xs font-bold text-white hover:bg-fm-primary/90">
                        Add fact
                    </button>
                </div>
            </form>
        </section>

        {{-- (e) Missing Information Prompts --}}
        @if ($missingFields !== [])
            <section aria-labelledby="heading-missing" class="space-y-3">
                <div>
                    <h2 id="heading-missing" class="text-lg font-bold text-fm-text">Missing information</h2>
                    <p class="text-xs text-fm-muted">We didn’t find these details in your sources. Provide them now or skip to keep those sections hidden.</p>
                </div>

                <div class="grid gap-3 md:grid-cols-2">
                    @foreach ($missingFields as $field => $meta)
                        <x-data.missing-info-card :field="$field" :meta="$meta" :project="$project" />
                    @endforeach
                </div>
            </section>
        @endif

        {{-- Audit History --}}
        @if ($audits->isNotEmpty())
            <section aria-labelledby="heading-audit" class="space-y-3">
                <details class="rounded-xl border border-fm-text/10 bg-white p-4 shadow-sm">
                    <summary id="heading-audit" class="cursor-pointer text-sm font-bold text-fm-text">
                        Audit history ({{ $audits->count() }} events · rejected &amp; edited values preserved)
                    </summary>
                    <div class="mt-3 divide-y divide-fm-text/10 text-xs">
                        @foreach ($audits as $audit)
                            <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                                <div class="space-y-0.5">
                                    <span class="rounded bg-fm-bg px-1.5 py-0.5 font-bold uppercase text-fm-primary">{{ $audit->action }}</span>
                                    <span class="font-semibold text-fm-text">{{ $audit->fact?->field }}</span>
                                    @if ($audit->old_value)
                                        <span class="text-fm-muted">Old: “{{ $audit->old_value }}”</span>
                                    @endif
                                    @if ($audit->new_value)
                                        <span class="text-fm-text">New: “{{ $audit->new_value }}”</span>
                                    @endif
                                </div>
                                <span class="text-fm-muted">by {{ $audit->by }} · {{ $audit->created_at?->diffForHumans() }}</span>
                            </div>
                        @endforeach
                    </div>
                </details>
            </section>
        @endif
    </div>

    {{-- Sticky Action Bar --}}
    <div class="fixed inset-x-0 bottom-0 z-20 border-t border-fm-primary/15 bg-fm-surface/95 backdrop-blur">
        <div class="mx-auto flex max-w-5xl flex-col items-stretch justify-between gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:px-6">
            <div class="text-xs">
                @if (! $readiness['can_generate'])
                    <p class="font-bold text-fm-danger">{{ implode(' ', $readiness['blockers']) }}</p>
                @elseif ($readiness['unconfirmed_menu_items_count'] > 0)
                    <p class="font-semibold text-amber-800">
                        Ready to confirm. Note: {{ $readiness['unconfirmed_menu_items_count'] }} unconfirmed menu row(s) will be ignored.
                    </p>
                @else
                    <p class="font-semibold text-fm-primary">All conflicts resolved and required selections complete.</p>
                @endif
            </div>

            <div class="flex items-center gap-3">
                <a href="{{ route('projects.sources', $project->token) }}" class="text-xs font-semibold text-fm-muted hover:text-fm-text">
                    ← Back to Sources
                </a>

                <form action="{{ route('projects.generate', $project->token) }}" method="POST">
                    @csrf
                    <button
                        type="submit"
                        @disabled(! $readiness['can_generate'])
                        class="min-h-[44px] rounded-xl px-5 py-2.5 text-xs font-bold text-white transition {{ $readiness['can_generate'] ? 'bg-fm-primary hover:bg-fm-primary/90 shadow-sm' : 'cursor-not-allowed bg-fm-primary/35' }}"
                    >
                        Generate website →
                    </button>
                </form>
            </div>
        </div>
    </div>
</x-layout.page-shell>
