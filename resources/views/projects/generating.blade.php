<x-layout.page-shell title="Generating website" step="generating" :project="$project">
    <div
        x-data="{
            payload: @js($initialPayload),
            timer: null,
            statusUrl: @js(route('projects.generating.status', $project->token)),
            init() {
                if (!this.payload.done) {
                    this.timer = setInterval(() => this.poll(), 2000);
                }
            },
            async poll() {
                try {
                    const res = await fetch(this.statusUrl, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!res.ok) return;
                    this.payload = await res.json();
                    if (this.payload.done && this.timer) {
                        clearInterval(this.timer);
                        this.timer = null;
                    }
                } catch (e) {
                    // Continue polling on transient network errors
                }
            }
        }"
        class="mx-auto max-w-3xl"
    >
        {{-- Calm Loading State --}}
        <template x-if="payload.project.status === 'generating'">
            <section aria-live="polite" class="flex min-h-[380px] flex-col items-center justify-center rounded-xl border border-fm-primary/15 bg-fm-surface p-8 text-center shadow-sm">
                <div class="mb-5 flex h-14 w-14 items-center justify-center rounded-2xl bg-fm-primary-soft text-fm-primary">
                    <svg class="h-7 w-7 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="3.5" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                    </svg>
                </div>
                <p class="text-xs font-bold uppercase tracking-wider text-fm-primary">Step 4 · Building Fresh Minimal Site</p>
                <h1 class="mt-2 text-2xl font-bold text-fm-text">Writing only from facts you confirmed.</h1>
                <p class="mt-2 max-w-md text-sm text-fm-muted">
                    Generating sections for <strong>{{ $project->business_name }}</strong> and verifying every factual claim with Trust Receipts…
                </p>
                <div class="mt-6 w-full max-w-sm space-y-2.5">
                    <div class="h-3 w-full animate-pulse rounded-full bg-fm-primary-soft/60"></div>
                    <div class="h-3 w-4/5 animate-pulse rounded-full bg-fm-primary-soft/40"></div>
                    <div class="h-3 w-3/5 animate-pulse rounded-full bg-fm-primary-soft/30"></div>
                </div>
            </section>
        </template>

        {{-- Friendly Error State --}}
        <template x-if="payload.project.status === 'generation_failed'">
            <section role="alert" class="rounded-xl border border-fm-danger/30 bg-rose-50/60 p-8 shadow-sm">
                <p class="text-xs font-bold uppercase tracking-wider text-fm-danger">Generation paused</p>
                <h1 class="mt-1 text-2xl font-bold text-fm-text">We couldn’t finish building the draft</h1>
                <p class="mt-2 text-sm text-fm-text" x-text="payload.project.generation_error || 'An unexpected error occurred while generating your website.'"></p>
                <p class="mt-2 text-xs text-fm-muted">All of your confirmed facts and menu confirmations are safely saved.</p>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <form action="{{ route('projects.generate', $project->token) }}" method="POST">
                        @csrf
                        <button type="submit" class="min-h-[44px] rounded-xl bg-fm-primary px-5 py-2.5 text-xs font-bold text-white hover:bg-fm-primary/90">
                            Retry generation
                        </button>
                    </form>
                    <a href="{{ route('projects.review', $project->token) }}" class="min-h-[44px] inline-flex items-center rounded-xl border border-fm-text/20 bg-white px-4 py-2.5 text-xs font-semibold text-fm-text hover:bg-fm-bg">
                        ← Back to Review facts
                    </a>
                </div>
            </section>
        </template>

        {{-- Completed Generation Summary --}}
        <template x-if="(payload.project.status === 'generated' || payload.project.status === 'published') && payload.site">
            <section class="space-y-6 rounded-xl border border-fm-primary/15 bg-fm-surface p-6 shadow-sm sm:p-8">
                <div class="flex flex-col justify-between gap-4 border-b border-fm-text/10 pb-5 sm:flex-row sm:items-center">
                    <div>
                        <span class="inline-flex items-center rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">
                            Draft generated &amp; fact-checked
                        </span>
                        <h1 class="mt-2 text-2xl font-bold text-fm-text">{{ $project->business_name }}</h1>
                        <p class="mt-1 text-xs text-fm-muted">
                            Theme: <strong>Fresh Minimal</strong> · Slug: <code>/s/<span x-text="payload.site.slug"></span></code>
                        </p>
                    </div>

                    <div class="rounded-xl border border-fm-primary/20 bg-fm-primary-soft/45 px-4 py-3 text-center">
                        <p class="text-[11px] font-bold uppercase tracking-wider text-fm-primary">Trust Score</p>
                        <p class="text-2xl font-bold text-fm-text"><span x-text="payload.site.trust_score"></span>%</p>
                        <p class="text-[11px] text-fm-muted">claims verified</p>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="rounded-xl border border-emerald-200 bg-emerald-50/60 p-3.5">
                        <p class="text-xs font-semibold text-emerald-800">Verified sentences</p>
                        <p class="mt-1 text-xl font-bold text-emerald-900" x-text="payload.site.verified_count"></p>
                    </div>
                    <div class="rounded-xl border border-amber-200 bg-amber-50/60 p-3.5">
                        <p class="text-xs font-semibold text-amber-800">Marketing wording</p>
                        <p class="mt-1 text-xl font-bold text-amber-900" x-text="payload.site.wording_count"></p>
                    </div>
                    <div class="rounded-xl border border-rose-200 bg-rose-50/60 p-3.5">
                        <p class="text-xs font-semibold text-fm-danger">Unsupported claims flagged</p>
                        <p class="mt-1 text-xl font-bold text-fm-danger" x-text="payload.site.unsupported_count"></p>
                    </div>
                </div>

                <div>
                    <h2 class="text-sm font-bold text-fm-text">Generated sections (<span x-text="payload.site.sections.length"></span>)</h2>
                    <p class="mt-0.5 text-xs text-fm-muted">Only sections backed by confirmed facts or confirmed menu/media items were created.</p>
                    <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                        <template x-for="sec in payload.site.sections" :key="sec.id">
                            <li class="flex items-center justify-between rounded-xl border border-fm-text/10 bg-fm-bg/60 px-3.5 py-2.5 text-xs">
                                <span class="font-bold text-fm-text" x-text="sec.label"></span>
                                <span class="text-fm-muted"><span x-text="sec.sentences_count"></span> sentence(s)</span>
                            </li>
                        </template>
                    </ul>
                </div>

                <div class="flex flex-wrap items-center justify-between gap-3 border-t border-fm-text/10 pt-5">
                    <a href="{{ route('projects.review', $project->token) }}" class="text-xs font-semibold text-fm-muted hover:text-fm-text">
                        ← Back to Review facts
                    </a>
                    <div class="flex items-center gap-3">
                        <form action="{{ route('projects.generate', $project->token) }}" method="POST">
                            @csrf
                            <button type="submit" class="min-h-[42px] rounded-xl border border-fm-primary/30 bg-white px-4 py-2 text-xs font-bold text-fm-primary hover:bg-fm-primary-soft/40">
                                Regenerate draft
                            </button>
                        </form>
                        <a href="{{ route('projects.editor', $project->token) }}" class="inline-flex min-h-[42px] items-center rounded-xl bg-fm-primary px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-fm-primary/90">
                            Open Visual Editor →
                        </a>
                    </div>
                </div>
            </section>
        </template>
    </div>
</x-layout.page-shell>
