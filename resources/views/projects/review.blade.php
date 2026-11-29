<x-layout.page-shell title="Does this look right?" step="review" :project="$project">
    <script>
        window.reviewPostJson = async function (url, method, payload) {
            const csrf = document.querySelector('meta[name="csrf-token"]')?.getAttribute('content') || '';
            const res = await fetch(url, {
                method: method,
                headers: {
                    'Accept': 'application/json',
                    'Content-Type': 'application/json',
                    'X-CSRF-TOKEN': csrf,
                },
                body: method === 'GET' ? undefined : JSON.stringify(payload || {}),
            });
            const data = await res.json().catch(() => ({}));
            if (!res.ok) {
                throw new Error(data.message || "That didn't save. Try again.");
            }
            return data;
        };
    </script>

    @php
        $needsCategory = $confirmedCategoryFact === null;
        $needsCandidates = $readiness['needs_candidate_selection'];
        $hasMenuItems = $menuGroups->isNotEmpty();
        $hasConflicts = $conflicts !== [];
        $hasUnverifiedFacts = $activeFacts->where('status', 'unverified')->isNotEmpty();
        $hasMissing = $missingFields !== [];
    @endphp

    <div
        x-data="{
            summary: @js($initialReviewState['summary']),
            selectedCategory: @js($suggestedCategory),
            categoryConfirmed: @js(! $needsCategory),
            categoryOpen: @js($needsCategory),
            categoryBusy: false,
            categorySaved: false,
            categoryError: '',

            selectedCandidateId: @js(optional($candidates->firstWhere('selected', true))->id),
            selectedCandidateName: @js(optional($candidates->firstWhere('selected', true))->name ?? ''),
            candidatesOpen: @js($needsCandidates),
            candidateBusyId: null,
            candidateError: '',

            addedFacts: [],
            newFactField: 'phone',
            newFactValue: '',
            newFactBusy: false,
            newFactSaved: false,
            newFactError: '',

            menuBatchBusy: false,
            menuBatchSaved: false,
            menuBatchError: '',

            init() {
                try {
                    const savedY = sessionStorage.getItem('review_scroll_y');
                    if (savedY !== null) {
                        sessionStorage.removeItem('review_scroll_y');
                        const y = parseInt(savedY, 10);
                        if (!Number.isNaN(y) && y > 0) {
                            requestAnimationFrame(() => window.scrollTo(0, y));
                        }
                    }
                } catch (e) {
                    // Ignore storage errors cleanly
                }
            },
            rememberScroll() {
                try {
                    sessionStorage.setItem('review_scroll_y', String(window.scrollY || 0));
                } catch (e) {
                    // Ignore storage errors cleanly
                }
            },
            async submitCategory() {
                this.categoryBusy = true;
                this.categoryError = '';
                try {
                    const res = await window.reviewPostJson(
                        @js(route('projects.review.category', $project->token)),
                        'POST',
                        { category: this.selectedCategory }
                    );
                    this.categoryConfirmed = true;
                    this.categoryOpen = false;
                    this.categorySaved = true;
                    this.summary = res.summary;
                    setTimeout(() => { this.categorySaved = false; }, 2200);
                } catch (e) {
                    this.categoryError = 'That didn\'t save. Try again.';
                } finally {
                    this.categoryBusy = false;
                }
            },
            async chooseCandidate(id, name) {
                this.candidateBusyId = id;
                this.candidateError = '';
                try {
                    const res = await window.reviewPostJson(
                        @js(route('projects.review.candidates', $project->token)),
                        'POST',
                        { candidate_id: id }
                    );
                    this.selectedCandidateId = id;
                    this.selectedCandidateName = res.chosen_candidate_name || name;
                    this.candidatesOpen = false;
                    this.summary = res.summary;
                } catch (e) {
                    this.candidateError = 'That didn\'t save. Try again.';
                } finally {
                    this.candidateBusyId = null;
                }
            },
            async addCustomFact() {
                const trimmed = this.newFactValue.trim();
                if (!trimmed) return;
                this.newFactBusy = true;
                this.newFactError = '';
                try {
                    const res = await window.reviewPostJson(
                        @js(route('projects.review.facts.store', $project->token)),
                        'POST',
                        { field: this.newFactField, value: trimmed }
                    );
                    if (res.fact) {
                        this.addedFacts.push(res.fact);
                    }
                    this.newFactValue = '';
                    this.newFactSaved = true;
                    this.summary = res.summary;
                    setTimeout(() => { this.newFactSaved = false; }, 2200);
                } catch (e) {
                    this.newFactError = 'That didn\'t save. Try again.';
                } finally {
                    this.newFactBusy = false;
                }
            }
        }"
        @review-summary.window="summary = $event.detail"
        @review-fact-added.window="addedFacts.push($event.detail)"
        class="space-y-6"
    >
        {{-- One big headline + one line of instruction --}}
        <div class="builder-card p-6 sm:p-8">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-end">
                <div>
                    <h1 class="text-3xl font-extrabold text-[#1E1B4B] sm:text-4xl">Does this look right?</h1>
                    <p class="mt-1.5 text-base text-[#6B6A8F]">
                        Tick what's correct. Anything you don't confirm stays off your site.
                    </p>
                </div>

                @if ($unextractedCount > 0)
                    <form action="{{ route('projects.review.extract', $project->token) }}" method="POST" @submit="rememberScroll()">
                        @csrf
                        <button type="submit" class="btn-secondary !min-h-[40px] !text-xs">
                            Read {{ $unextractedCount }} waiting item(s)
                        </button>
                    </form>
                @endif
            </div>
        </div>

        @if ($errors->any())
            <div role="alert" class="rounded-[20px] border border-[#E11D48]/35 bg-rose-50 px-5 py-4 text-sm text-[#E11D48]">
                <ul class="list-disc pl-5 text-[13px] font-semibold">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid items-start gap-6 lg:grid-cols-12 lg:gap-8">
            {{-- Left Column: Business Category + Numbered Review Cards (1..5) --}}
            <div class="min-w-0 space-y-5 lg:col-span-8">

                {{-- Business Category Selector --}}
                <section
                    id="category"
                    aria-labelledby="heading-category"
                    :class="!categoryConfirmed ? '!border-2 !border-[#4338F0] ring-4 ring-[#D7F55C]/45' : ''"
                    class="builder-card scroll-mt-24 overflow-hidden p-5 sm:p-6"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span
                                :class="!categoryConfirmed ? 'bg-[#4338F0] text-[#D7F55C]' : 'bg-[#D7F55C] text-[#1E1B4B]'"
                                class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full font-['Bricolage_Grotesque'] text-sm font-extrabold"
                            >
                                ★
                            </span>
                            <div>
                                <h2 id="heading-category" class="text-xl font-extrabold text-[#1E1B4B]">What kind of business is this?</h2>
                                <p x-show="categoryOpen" class="text-[13px] font-semibold text-[#6B6A8F]">
                                    We pick matching colors and fonts from this. Click one chip and confirm.
                                </p>
                                <p x-show="!categoryOpen" x-cloak class="text-[13px] font-semibold text-[#6B6A8F]">
                                    Confirmed: <strong class="text-[#1E1B4B]" x-text="selectedCategory"></strong>
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            <span x-show="categorySaved" x-cloak class="badge-ready">✓ Saved</span>
                            <span x-show="!categoryConfirmed" class="badge-ready">Needs you</span>
                            <span x-show="categoryConfirmed && !categorySaved" x-cloak class="badge-ready">✓ Done</span>
                            <button
                                x-show="categoryConfirmed"
                                x-cloak
                                type="button"
                                @click="categoryOpen = !categoryOpen"
                                class="rounded-full px-3 py-1 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF]"
                            >
                                <span x-text="categoryOpen ? 'Hide' : 'Edit'"></span>
                            </button>
                        </div>
                    </div>

                    <form
                        x-show="categoryOpen"
                        action="{{ route('projects.review.category', $project->token) }}"
                        method="POST"
                        @submit.prevent="submitCategory()"
                        class="mt-4 space-y-4"
                    >
                        @csrf
                        <input type="hidden" name="category" :value="selectedCategory">

                        <div class="flex flex-wrap gap-2">
                            @foreach ($categories as $cat)
                                <button
                                    type="button"
                                    @click="selectedCategory = @js($cat)"
                                    :class="selectedCategory === @js($cat)
                                        ? 'bg-[#4338F0] text-white border-[#4338F0] ring-2 ring-[#D7F55C]'
                                        : 'bg-[#F5F5FF] text-[#1E1B4B] border-[#9B5CF6]/30 hover:border-[#4338F0]'"
                                    class="rounded-full border px-4 py-2 text-[13px] font-semibold transition"
                                >
                                    {{ $cat }}
                                </button>
                            @endforeach
                        </div>

                        <p x-show="categoryError" x-cloak role="alert" class="text-[13px] font-semibold text-[#E11D48]" x-text="categoryError"></p>

                        <div class="flex justify-end">
                            <button type="submit" :disabled="categoryBusy" class="btn-primary !min-h-[42px] !py-1.5 !pl-4 !pr-2 text-xs">
                                <span x-show="!categoryBusy">Confirm category</span>
                                <span x-show="categoryBusy" x-cloak class="inline-flex items-center gap-1.5">
                                    <svg class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                    </svg>
                                    Saving…
                                </span>
                                <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
                            </button>
                        </div>
                    </form>
                </section>

                {{-- 1. Which business is yours? --}}
                @if ($candidates->isNotEmpty())
                    <section
                        id="candidates"
                        aria-labelledby="heading-candidates"
                        :class="summary.needs_candidate_selection ? '!border-2 !border-[#4338F0] ring-4 ring-[#D7F55C]/45' : ''"
                        class="builder-card scroll-mt-24 p-5 sm:p-6"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span
                                    :class="summary.needs_candidate_selection ? 'bg-[#4338F0] text-[#D7F55C]' : 'bg-[#D7F55C] text-[#1E1B4B]'"
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full font-['Bricolage_Grotesque'] text-sm font-extrabold"
                                >
                                    1
                                </span>
                                <div>
                                    <h2 id="heading-candidates" class="text-xl font-extrabold text-[#1E1B4B]">1. Which business is yours?</h2>
                                    <p x-show="candidatesOpen" class="text-[13px] font-semibold text-[#6B6A8F]">
                                        Pick your matching public listing so we never mix details from another place.
                                    </p>
                                    <p x-show="!candidatesOpen && selectedCandidateName" x-cloak class="text-[13px] font-semibold text-[#6B6A8F]">
                                        Chosen: <strong class="text-[#1E1B4B]" x-text="selectedCandidateName"></strong>
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <span x-show="summary.needs_candidate_selection" class="badge-ready">Needs you</span>
                                <span x-show="!summary.needs_candidate_selection" x-cloak class="badge-ready">✓ Done</span>
                                <button
                                    x-show="!summary.needs_candidate_selection"
                                    x-cloak
                                    type="button"
                                    @click="candidatesOpen = !candidatesOpen"
                                    class="rounded-full px-3 py-1 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF]"
                                >
                                    <span x-text="candidatesOpen ? 'Hide' : 'Edit'"></span>
                                </button>
                            </div>
                        </div>

                        <p x-show="candidateError" x-cloak role="alert" class="mt-3 text-[13px] font-semibold text-[#E11D48]" x-text="candidateError"></p>

                        <div x-show="candidatesOpen" class="mt-4 grid gap-3 sm:grid-cols-2">
                            @foreach ($candidates as $candidate)
                                <x-data.candidate-card :candidate="$candidate" :project="$project" />
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- 2. Check your menu and prices (auto-save on checkbox/edit + optional Save button) --}}
                @if ($hasMenuItems)
                    @php
                        $confirmedMenuCount = $project->menuItems->where('confirmed', true)->count();
                        $totalMenuCount = $project->menuItems->count();
                        $menuDone = $confirmedMenuCount > 0 && ! $project->menuItems->where('confirmed', false)->contains(fn ($m) => ($m->confidence ?? 1.0) >= 0.80);
                    @endphp
                    <section
                        id="menu"
                        x-data="{
                            open: @js(! $menuDone),
                            batchBusy: false,
                            batchSaved: false,
                            batchError: '',
                            async saveBatchMenu(formEl) {
                                this.batchBusy = true;
                                this.batchError = '';
                                try {
                                    const fd = new FormData(formEl);
                                    const items = {};
                                    for (const [k, v] of fd.entries()) {
                                        const m = k.match(/^items\[(\d+)\]\[(\w+)\]$/);
                                        if (m) {
                                            items[m[1]] = items[m[1]] || {};
                                            items[m[1]][m[2]] = (m[2] === 'confirmed' || m[2] === 'delete') ? true : v;
                                        }
                                    }
                                    const res = await window.reviewPostJson(
                                        @js(route('projects.review.menu-items', $project->token)),
                                        'POST',
                                        { items }
                                    );
                                    this.batchSaved = true;
                                    setTimeout(() => { this.batchSaved = false; }, 2200);
                                    window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                                } catch (e) {
                                    this.batchError = 'That didn\'t save. Try again.';
                                } finally {
                                    this.batchBusy = false;
                                }
                            }
                        }"
                        aria-labelledby="heading-menu"
                        class="builder-card scroll-mt-24 p-5 sm:p-6 {{ ! $menuDone ? '!border-2 !border-[#4338F0] ring-4 ring-[#D7F55C]/45' : '' }}"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full {{ ! $menuDone ? 'bg-[#4338F0] text-[#D7F55C]' : 'bg-[#D7F55C] text-[#1E1B4B]' }} font-['Bricolage_Grotesque'] text-sm font-extrabold">
                                    2
                                </span>
                                <div>
                                    <h2 id="heading-menu" class="text-xl font-extrabold text-[#1E1B4B]">2. Check your menu and prices</h2>
                                    <p x-show="open" class="text-[13px] font-semibold text-[#6B6A8F]">
                                        Tick Confirm on any row — changes save right away in the background.
                                    </p>
                                    <p x-show="!open" x-cloak class="text-[13px] font-semibold text-[#6B6A8F]">
                                        <span x-text="summary.confirmed_menu_count"></span> of <span x-text="summary.total_menu_count"></span> items confirmed
                                    </p>
                                </div>
                            </div>

                            <div class="flex items-center gap-2">
                                <span x-show="batchSaved" x-cloak class="badge-ready">✓ Saved</span>
                                @if (! $menuDone)
                                    <span class="badge-ready">Needs you</span>
                                @else
                                    <span class="badge-ready">✓ Done</span>
                                @endif
                                <button type="button" @click="open = !open" class="rounded-full px-3 py-1 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF]">
                                    <span x-text="open ? 'Hide' : 'Edit'"></span>
                                </button>
                            </div>
                        </div>

                        <div x-show="open" class="mt-4 space-y-5">
                            @foreach ($menuGroups as $group)
                                @php
                                    $source = $group['source'];
                                    $isImage = $source && $source->type === 'image' && $source->path;
                                @endphp
                                <div class="grid gap-5 rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/50 p-4 lg:grid-cols-12">
                                    <div class="lg:col-span-4">
                                        <p class="mb-2 text-[13px] font-semibold text-[#1E1B4B]">{{ $source?->label ?? 'Uploaded file' }}</p>
                                        @if ($isImage)
                                            <img
                                                src="{{ route('projects.sources.preview', [$project->token, $source->id]) }}"
                                                alt="Uploaded menu or price list {{ $source->label }}"
                                                class="max-h-72 w-full rounded-2xl border border-[#9B5CF6]/20 bg-white object-contain"
                                            >
                                        @else
                                            <div class="flex h-40 items-center justify-center rounded-2xl border border-dashed border-[#9B5CF6]/30 bg-white p-4 text-center text-[13px] font-semibold text-[#6B6A8F]">
                                                <div>
                                                    <p class="font-bold uppercase text-[#4338F0]">{{ $source?->type ?? 'Document' }}</p>
                                                    <p class="mt-1 break-words">{{ $source?->label ?? 'Uploaded file' }}</p>
                                                </div>
                                            </div>
                                        @endif
                                    </div>

                                    <form
                                        action="{{ route('projects.review.menu-items', $project->token) }}"
                                        method="POST"
                                        @submit.prevent="saveBatchMenu($el)"
                                        class="space-y-3 lg:col-span-8"
                                    >
                                        @csrf
                                        <div class="space-y-2.5">
                                            @foreach ($group['items'] as $item)
                                                @php
                                                    $lowConfidence = ($item->confidence ?? 1.0) < 0.80;
                                                @endphp
                                                <div
                                                    x-data="{
                                                        id: {{ $item->id }},
                                                        name: @js($item->name),
                                                        price: @js($item->price ?? ''),
                                                        description: @js($item->description ?? ''),
                                                        confirmed: @js((bool) $item->confirmed),
                                                        deleted: false,
                                                        busy: false,
                                                        savedTick: false,
                                                        errorMsg: '',
                                                        async autoSave(forceDelete = false) {
                                                            if (!this.name.trim()) {
                                                                this.errorMsg = 'Item name cannot be empty.';
                                                                return;
                                                            }
                                                            this.busy = true;
                                                            this.errorMsg = '';
                                                            try {
                                                                const payloadRow = {
                                                                    name: this.name.trim(),
                                                                    price: this.price.trim(),
                                                                    description: this.description.trim(),
                                                                    confirmed: this.confirmed ? 1 : 0,
                                                                };
                                                                if (forceDelete) {
                                                                    payloadRow.delete = 1;
                                                                }
                                                                const res = await window.reviewPostJson(
                                                                    @js(route('projects.review.menu-items', $project->token)),
                                                                    'POST',
                                                                    { items: { [this.id]: payloadRow } }
                                                                );
                                                                if (forceDelete || (res.deleted_ids || []).includes(this.id)) {
                                                                    this.deleted = true;
                                                                } else {
                                                                    this.savedTick = true;
                                                                    setTimeout(() => { this.savedTick = false; }, 2000);
                                                                }
                                                                window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                                                            } catch (e) {
                                                                this.errorMsg = 'That didn\'t save. Try again.';
                                                            } finally {
                                                                this.busy = false;
                                                            }
                                                        }
                                                    }"
                                                    x-show="!deleted"
                                                    :class="confirmed
                                                        ? 'border-[#4338F0]/35 bg-[#D7F55C]/20'
                                                        : ({{ $lowConfidence ? 'true' : 'false' }} ? 'border-[#F59E0B] bg-amber-50/70' : 'border-[#9B5CF6]/20 bg-white')"
                                                    class="rounded-2xl border p-3 transition"
                                                >
                                                    <div class="mb-2 flex flex-wrap items-center justify-between gap-2">
                                                        <div class="flex flex-wrap items-center gap-2">
                                                            <label class="inline-flex cursor-pointer items-center gap-2 text-[13px] font-semibold text-[#1E1B4B]">
                                                                <input
                                                                    type="checkbox"
                                                                    name="items[{{ $item->id }}][confirmed]"
                                                                    value="1"
                                                                    x-model="confirmed"
                                                                    @change="autoSave(false)"
                                                                    class="h-4 w-4 rounded accent-[#4338F0]"
                                                                >
                                                                <span>Confirm</span>
                                                            </label>
                                                            @if ($lowConfidence)
                                                                <span class="rounded-full bg-[#F59E0B]/20 px-2.5 py-0.5 text-[12px] font-semibold text-amber-950">
                                                                    Needs a quick look ({{ (int) round(($item->confidence ?? 0) * 100) }}%)
                                                                </span>
                                                            @else
                                                                <span class="badge-ready !py-0.5 !text-[12px]">
                                                                    Matches file
                                                                </span>
                                                            @endif

                                                            <span x-show="busy" x-cloak class="inline-flex items-center gap-1 text-[12px] font-semibold text-[#4338F0]">
                                                                <svg class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                                                </svg>
                                                                Saving…
                                                            </span>
                                                            <span x-show="savedTick && !busy" x-cloak class="rounded-full bg-[#D7F55C] px-2 py-0.5 text-[11px] font-bold text-[#1E1B4B]">✓ Saved</span>
                                                        </div>

                                                        <button
                                                            type="button"
                                                            @click="autoSave(true)"
                                                            :disabled="busy"
                                                            class="inline-flex items-center gap-1 rounded-full px-2 py-0.5 text-[13px] font-semibold text-[#E11D48] hover:bg-rose-50 disabled:opacity-50"
                                                        >
                                                            Remove
                                                        </button>
                                                    </div>

                                                    <div class="grid gap-2 sm:grid-cols-12">
                                                        <div class="sm:col-span-5">
                                                            <label for="menu-name-{{ $item->id }}" class="sr-only">Item name</label>
                                                            <input
                                                                id="menu-name-{{ $item->id }}"
                                                                name="items[{{ $item->id }}][name]"
                                                                type="text"
                                                                required
                                                                x-model="name"
                                                                @change="autoSave(false)"
                                                                @keydown.enter.prevent="autoSave(false)"
                                                                class="min-h-[38px] w-full rounded-xl border border-[#9B5CF6]/30 bg-white px-2.5 py-1.5 text-sm text-[#1E1B4B]"
                                                            >
                                                        </div>
                                                        <div class="sm:col-span-3">
                                                            <label for="menu-price-{{ $item->id }}" class="sr-only">Price</label>
                                                            <input
                                                                id="menu-price-{{ $item->id }}"
                                                                name="items[{{ $item->id }}][price]"
                                                                type="text"
                                                                x-model="price"
                                                                @change="autoSave(false)"
                                                                @keydown.enter.prevent="autoSave(false)"
                                                                placeholder="Price"
                                                                class="min-h-[38px] w-full rounded-xl border border-[#9B5CF6]/30 bg-white px-2.5 py-1.5 text-sm text-[#1E1B4B]"
                                                            >
                                                        </div>
                                                        <div class="sm:col-span-4">
                                                            <label for="menu-desc-{{ $item->id }}" class="sr-only">Description</label>
                                                            <input
                                                                id="menu-desc-{{ $item->id }}"
                                                                name="items[{{ $item->id }}][description]"
                                                                type="text"
                                                                x-model="description"
                                                                @change="autoSave(false)"
                                                                @keydown.enter.prevent="autoSave(false)"
                                                                placeholder="Short note (optional)"
                                                                class="min-h-[38px] w-full rounded-xl border border-[#9B5CF6]/30 bg-white px-2.5 py-1.5 text-sm text-[#1E1B4B]"
                                                            >
                                                        </div>
                                                    </div>

                                                    <p x-show="errorMsg" x-cloak role="alert" class="mt-1.5 text-[12px] font-semibold text-[#E11D48]" x-text="errorMsg"></p>
                                                </div>
                                            @endforeach
                                        </div>

                                        <p x-show="batchError" x-cloak role="alert" class="text-[13px] font-semibold text-[#E11D48]" x-text="batchError"></p>

                                        <div class="flex items-center justify-between gap-2 pt-1">
                                            <span class="text-[12px] font-semibold text-[#6B6A8F]">Rows auto-save as you edit or tick them.</span>
                                            <button type="submit" :disabled="batchBusy" class="btn-secondary !min-h-[40px] !text-xs">
                                                <span x-show="!batchBusy">Save menu confirmations</span>
                                                <span x-show="batchBusy" x-cloak>Saving…</span>
                                            </button>
                                        </div>
                                    </form>
                                </div>
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- 3. A few things don't match --}}
                @if ($hasConflicts)
                    <section
                        id="conflicts"
                        x-data="{ open: true }"
                        aria-labelledby="heading-conflicts"
                        :class="summary.unresolved_conflicts_count > 0 ? '!border-2 !border-[#4338F0] ring-4 ring-[#D7F55C]/45' : ''"
                        class="builder-card scroll-mt-24 p-5 sm:p-6"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span
                                    :class="summary.unresolved_conflicts_count > 0 ? 'bg-[#4338F0] text-[#D7F55C]' : 'bg-[#D7F55C] text-[#1E1B4B]'"
                                    class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full font-['Bricolage_Grotesque'] text-sm font-extrabold"
                                >
                                    3
                                </span>
                                <div>
                                    <h2 id="heading-conflicts" class="text-xl font-extrabold text-[#1E1B4B]">3. A few things don't match</h2>
                                    <p class="text-[13px] font-semibold text-[#6B6A8F]">
                                        Different sources listed different details. Pick the answer that belongs on your site.
                                    </p>
                                </div>
                            </div>
                            <span x-show="summary.unresolved_conflicts_count > 0" class="badge-ready">Needs you</span>
                            <span x-show="summary.unresolved_conflicts_count === 0" x-cloak class="badge-ready">✓ All resolved</span>
                        </div>

                        <div x-show="open" class="mt-4 space-y-5">
                            @foreach ($conflicts as $conflict)
                                <x-data.conflict-group :conflict="$conflict" :project="$project" />
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- 4. All the details we found --}}
                <section
                    id="facts"
                    x-data="{ open: @js($hasUnverifiedFacts || $activeFacts->isEmpty()) }"
                    aria-labelledby="heading-facts"
                    class="builder-card scroll-mt-24 p-5 sm:p-6 {{ $hasUnverifiedFacts ? '!border-2 !border-[#4338F0] ring-4 ring-[#D7F55C]/45' : '' }}"
                >
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <div class="flex items-center gap-3">
                            <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full {{ $hasUnverifiedFacts ? 'bg-[#4338F0] text-[#D7F55C]' : 'bg-[#D7F55C] text-[#1E1B4B]' }} font-['Bricolage_Grotesque'] text-sm font-extrabold">
                                4
                            </span>
                            <div>
                                <h2 id="heading-facts" class="text-xl font-extrabold text-[#1E1B4B]">4. All the details we found</h2>
                                <p x-show="open" class="text-[13px] font-semibold text-[#6B6A8F]">
                                    Edit any value inline (saves on Enter or click away), confirm, reject, or add your own.
                                </p>
                                <p x-show="!open" x-cloak class="text-[13px] font-semibold text-[#6B6A8F]">
                                    {{ $activeFacts->count() }} details checked and ready
                                </p>
                            </div>
                        </div>

                        <div class="flex items-center gap-2">
                            @if (! $hasUnverifiedFacts && $activeFacts->isNotEmpty())
                                <span class="badge-ready">✓ Done</span>
                            @endif
                            <button type="button" @click="open = !open" class="rounded-full px-3 py-1 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF]">
                                <span x-text="open ? 'Hide' : 'Edit'"></span>
                            </button>
                        </div>
                    </div>

                    <div x-show="open" class="mt-4 space-y-4">
                        <x-data.fact-table :facts="$activeFacts" :project="$project" />

                        <form
                            action="{{ route('projects.review.facts.store', $project->token) }}"
                            method="POST"
                            @submit.prevent="addCustomFact()"
                            class="rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/60 p-4"
                        >
                            @csrf
                            <div class="mb-2 flex items-center justify-between gap-2">
                                <p class="text-[13px] font-semibold text-[#1E1B4B]">Add another verified fact</p>
                                <span x-show="newFactSaved" x-cloak class="badge-ready !py-0.5 !text-[12px]">✓ Saved</span>
                            </div>
                            <div class="flex flex-col gap-2 sm:flex-row">
                                <label for="new-fact-field" class="sr-only">Fact field</label>
                                <select id="new-fact-field" name="field" x-model="newFactField" class="min-h-[42px] rounded-2xl border border-[#9B5CF6]/35 bg-white px-3 py-2 text-sm text-[#1E1B4B]">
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
                                    x-model="newFactValue"
                                    placeholder="Enter verified detail…"
                                    class="min-h-[42px] flex-1 rounded-2xl border border-[#9B5CF6]/35 bg-white px-3.5 py-2 text-sm text-[#1E1B4B]"
                                >
                                <button type="submit" :disabled="newFactBusy" class="btn-secondary !min-h-[42px] !text-xs">
                                    <span x-show="!newFactBusy">Add fact</span>
                                    <span x-show="newFactBusy" x-cloak class="inline-flex items-center gap-1">
                                        <svg class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                        </svg>
                                        Saving
                                    </span>
                                </button>
                            </div>
                            <p x-show="newFactError" x-cloak role="alert" class="mt-2 text-[13px] font-semibold text-[#E11D48]" x-text="newFactError"></p>
                        </form>
                    </div>
                </section>

                {{-- 5. Help us fill the gaps --}}
                @if ($hasMissing)
                    <section
                        id="gaps"
                        x-data="{ open: true }"
                        aria-labelledby="heading-missing"
                        class="builder-card scroll-mt-24 p-5 sm:p-6"
                    >
                        <div class="flex flex-wrap items-center justify-between gap-3">
                            <div class="flex items-center gap-3">
                                <span class="flex h-9 w-9 shrink-0 items-center justify-center rounded-full bg-[#F9A8D4]/55 font-['Bricolage_Grotesque'] text-sm font-extrabold text-[#1E1B4B]">
                                    5
                                </span>
                                <div>
                                    <h2 id="heading-missing" class="text-xl font-extrabold text-[#1E1B4B]">5. Help us fill the gaps</h2>
                                    <p class="text-[13px] font-semibold text-[#6B6A8F]">
                                        We didn't spot these yet. Fill them in now or skip to leave them off your site.
                                    </p>
                                </div>
                            </div>
                            <button type="button" @click="open = !open" class="rounded-full px-3 py-1 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF]">
                                <span x-text="open ? 'Hide' : 'Edit'"></span>
                            </button>
                        </div>

                        <div x-show="open" class="mt-4 grid gap-3 md:grid-cols-2">
                            @foreach ($missingFields as $field => $meta)
                                <x-data.missing-info-card :field="$field" :meta="$meta" :project="$project" />
                            @endforeach
                        </div>
                    </section>
                @endif

                {{-- Change History --}}
                @if ($audits->isNotEmpty())
                    <section aria-labelledby="heading-audit">
                        <details class="builder-card p-5">
                            <summary id="heading-audit" class="cursor-pointer font-['Bricolage_Grotesque'] text-base font-bold text-[#1E1B4B]">
                                Change history ({{ $audits->count() }} updates kept for your records)
                            </summary>
                            <div class="mt-3 divide-y divide-[#9B5CF6]/15 text-[13px]">
                                @foreach ($audits as $audit)
                                    <div class="flex flex-wrap items-center justify-between gap-2 py-2">
                                        <div class="space-y-0.5 break-words">
                                            <span class="rounded-full bg-[#F5F5FF] px-2 py-0.5 text-[11px] font-bold uppercase text-[#4338F0]">{{ str_replace('_', ' ', $audit->action) }}</span>
                                            <span class="font-semibold text-[#1E1B4B]">{{ str_replace('_', ' ', (string) $audit->fact?->field) }}</span>
                                            @if ($audit->old_value)
                                                <span class="text-[#6B6A8F]">From “{{ $audit->old_value }}”</span>
                                            @endif
                                            @if ($audit->new_value)
                                                <span class="text-[#1E1B4B]">To “{{ $audit->new_value }}”</span>
                                            @endif
                                        </div>
                                        <span class="text-[12px] font-semibold text-[#6B6A8F]">{{ $audit->created_at?->diffForHumans() }}</span>
                                    </div>
                                @endforeach
                            </div>
                        </details>
                    </section>
                @endif
            </div>

            {{-- Right Column (Desktop sticky summary card) --}}
            <aside class="hidden lg:col-span-4 lg:sticky lg:top-6 lg:block">
                <div class="builder-card p-6 space-y-5">
                    <div>
                        <span class="badge-ready">Summary</span>
                        <h2 class="mt-2 text-2xl font-extrabold text-[#1E1B4B]">{{ $project->business_name }}</h2>
                        @if ($project->city)
                            <p class="text-[13px] font-semibold text-[#6B6A8F]">{{ $project->city }}</p>
                        @endif
                    </div>

                    <div class="grid grid-cols-2 gap-3">
                        <div class="rounded-2xl bg-[#D7F55C]/45 p-3.5">
                            <p class="text-[13px] font-semibold text-[#1E1B4B]">Confirmed</p>
                            <p class="mt-0.5 font-['Bricolage_Grotesque'] text-2xl font-extrabold text-[#1E1B4B]" x-text="summary.confirmed_count"></p>
                        </div>
                        <div
                            :class="summary.attention_count > 0 ? 'bg-[#F59E0B]/20' : 'bg-[#F5F5FF]'"
                            class="rounded-2xl p-3.5"
                        >
                            <p :class="summary.attention_count > 0 ? 'text-amber-950' : 'text-[#4338F0]'" class="text-[13px] font-semibold">Needs attention</p>
                            <p
                                :class="summary.attention_count > 0 ? 'text-amber-950' : 'text-[#4338F0]'"
                                class="mt-0.5 font-['Bricolage_Grotesque'] text-2xl font-extrabold"
                                x-text="summary.attention_count"
                            ></p>
                        </div>
                    </div>

                    <p
                        :class="summary.can_create ? 'text-[#4338F0]' : 'text-amber-900'"
                        class="text-[13px] font-semibold"
                        x-text="summary.disabled_hint"
                    ></p>

                    <form id="review-generate-form" action="{{ route('projects.generate', $project->token) }}" method="POST" @submit="rememberScroll()">
                        @csrf
                        <button
                            type="submit"
                            :disabled="!summary.can_create"
                            :title="!summary.can_create ? summary.disabled_hint : 'Build your website draft from your confirmed facts'"
                            class="btn-primary w-full"
                        >
                            <span>Create my website</span>
                            <span class="btn-arrow" aria-hidden="true">→</span>
                        </button>
                    </form>
                </div>
            </aside>
        </div>

        <x-layout.step-footer
            :backHref="route('projects.sources', $project->token)"
            backLabel="Back to Sources"
            nextLabel="Create my website"
            nextForm="review-generate-form"
            nextDisabledExpr="!summary.can_create"
            nextTooltipExpr="summary.disabled_hint"
        >
            <x-slot:status>
                <span :class="summary.can_create ? 'text-[#4338F0]' : 'text-amber-900'" x-text="summary.disabled_hint"></span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
