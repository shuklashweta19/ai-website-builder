<x-layout.page-shell title="Your site is ready for a look" step="generating" :project="$project">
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
        class="mx-auto w-full max-w-[900px]"
    >
        {{-- Calm Animated Shapes Loading State (no plain spinner) --}}
        <template x-if="payload.project.status === 'generating'">
            <section aria-live="polite" class="builder-card flex min-h-[400px] flex-col items-center justify-center p-8 text-center">
                <div class="mb-5">
                    <svg class="animate-pulse-shape h-24 w-24" viewBox="0 0 96 96" fill="none" aria-hidden="true">
                        <circle cx="48" cy="48" r="42" fill="var(--highlight)" fill-opacity="0.45" />
                        <circle cx="48" cy="48" r="30" fill="var(--secondary)" fill-opacity="0.25" />
                        <rect x="28" y="30" width="40" height="36" rx="12" fill="var(--primary-dark)" />
                        <circle cx="40" cy="44" r="4" fill="var(--highlight)" />
                        <rect x="36" y="53" width="24" height="5" rx="2.5" fill="var(--on-primary)" />
                    </svg>
                </div>
                <span class="badge-ready">Shaping your website</span>
                <h1 class="mt-3 text-3xl font-extrabold text-[var(--text)]">Writing only from what you confirmed.</h1>
                <p class="mt-2 max-w-md text-base text-[var(--muted)]">
                    Putting together <strong>{{ $project->business_name }}</strong> and checking every detail against your confirmed facts…
                </p>
                <div class="mt-6 w-full max-w-sm space-y-2.5">
                    <div class="h-3 w-full animate-pulse rounded-full bg-[var(--info-soft)]"></div>
                    <div class="h-3 w-4/5 animate-pulse rounded-full bg-[var(--success-soft)]"></div>
                    <div class="h-3 w-3/5 animate-pulse rounded-full bg-[var(--pink-soft)]"></div>
                </div>
            </section>
        </template>

        {{-- Friendly Error State --}}
        <template x-if="payload.project.status === 'generation_failed'">
            <section role="alert" class="builder-card builder-alert-danger p-8">
                <span class="badge-danger px-3 py-1 text-[13px]">Needs a quick look</span>
                <h1 class="mt-3 text-3xl font-extrabold text-[var(--text)]">We couldn’t finish your draft just yet</h1>
                <p class="mt-2 text-base text-[var(--text)]" x-text="payload.project.generation_error || 'Something went wrong on our side. Please try again.'"></p>
                <p class="mt-1 text-[13px] font-semibold text-[var(--muted)]">Everything you confirmed is safely saved.</p>

                <div class="mt-6 flex flex-wrap items-center gap-3">
                    <form action="{{ route('projects.generate', $project->token) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-primary">
                            <span>Try again</span>
                            <span class="btn-arrow" aria-hidden="true">→</span>
                        </button>
                    </form>
                </div>
            </section>
        </template>

        {{-- Completed Generation Summary --}}
        <template x-if="(payload.project.status === 'generated' || payload.project.status === 'published') && payload.site">
            <section class="builder-card space-y-6 p-6 sm:p-8">
                <div class="flex flex-col justify-between gap-4 border-b border-[var(--border)] pb-5 sm:flex-row sm:items-center">
                    <div>
                        <span class="badge-ready">Ready</span>
                        <h1 class="mt-2 text-3xl font-extrabold text-[var(--text)]">Your site is ready for a look</h1>
                        <p class="mt-1 text-base text-[var(--muted)]">
                            {{ $project->business_name }} · Web link: <code class="builder-surface-2 rounded px-2 py-0.5 text-sm font-semibold text-[var(--primary-text)]">/s/<span x-text="payload.site.slug"></span></code>
                        </p>
                    </div>

                    <div
                        x-data="{ tip: false }"
                        @mouseenter="tip = true"
                        @mouseleave="tip = false"
                        class="builder-surface-2 relative cursor-help rounded-[20px] border px-5 py-3.5 text-center"
                    >
                        <p class="text-[13px] font-bold uppercase tracking-wider text-[var(--primary-text)]">Accuracy</p>
                        <p class="font-['Bricolage_Grotesque'] text-3xl font-extrabold text-[var(--text)]"><span x-text="payload.site.trust_score"></span>%</p>
                        <p class="text-[13px] font-semibold text-[var(--muted)]">every claim checked against your facts</p>

                        <div
                            x-show="tip"
                            x-cloak
                            role="tooltip"
                            class="builder-popover pointer-events-none absolute right-0 top-full z-20 mt-2 w-64 rounded-2xl p-3 text-left"
                        >
                            <p class="text-[13px] font-bold text-[var(--text)]">How Accuracy works</p>
                            <p class="mt-1 text-[13px] font-semibold text-[var(--muted)]">Backed by your facts ÷ (Backed by your facts + Needs your check) × 100. Friendly wording never lowers your score.</p>
                        </div>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="rounded-[20px] bg-[var(--success-soft)] p-4">
                        <p class="text-[13px] font-semibold text-[var(--success-text)]">Backed by your facts</p>
                        <p class="mt-1 font-['Bricolage_Grotesque'] text-2xl font-extrabold text-[var(--success-text)]" x-text="payload.site.verified_count"></p>
                    </div>
                    <div class="builder-surface-2 rounded-[20px] border p-4">
                        <p class="text-[13px] font-semibold text-[var(--text)]">Friendly wording</p>
                        <p class="mt-1 font-['Bricolage_Grotesque'] text-2xl font-extrabold text-[var(--text)]" x-text="payload.site.wording_count"></p>
                    </div>
                    <div class="builder-alert-warn rounded-[20px] p-4">
                        <p class="text-[13px] font-semibold">Needs your check</p>
                        <p class="mt-1 font-['Bricolage_Grotesque'] text-2xl font-extrabold" x-text="payload.site.unsupported_count"></p>
                    </div>
                </div>

                <div>
                    <h2 class="text-xl font-extrabold text-[var(--text)]">Sections on your page (<span x-text="payload.site.sections.length"></span>)</h2>
                    <p class="mt-0.5 text-[13px] font-semibold text-[var(--muted)]">Only sections backed by details you confirmed were created.</p>
                    <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                        <template x-for="sec in payload.site.sections" :key="sec.id">
                            <li class="builder-surface-2 flex items-center justify-between rounded-2xl border px-4 py-2.5 text-sm">
                                <span class="font-bold text-[var(--text)]" x-text="sec.label"></span>
                                <span class="text-[13px] font-semibold text-[var(--muted)]"><span x-text="sec.sentences_count"></span> line(s)</span>
                            </li>
                        </template>
                    </ul>
                </div>

                <div class="flex justify-start border-t border-[var(--border)] pt-4">
                    <form action="{{ route('projects.generate', $project->token) }}" method="POST">
                        @csrf
                        <button type="submit" class="btn-secondary !min-h-[40px] !text-xs">
                            Try a fresh draft
                        </button>
                    </form>
                </div>
            </section>
        </template>

        <x-layout.step-footer
            :backHref="route('projects.review', $project->token)"
            backLabel="Back to Review facts"
            nextLabel="Next: Editor"
            :nextHref="route('projects.editor', $project->token)"
            nextDisabledExpr="payload.project.status !== 'generated' && payload.project.status !== 'published'"
            nextTooltipExpr="'Wait a moment while we finish building your site.'"
        >
            <x-slot:status>
                <span x-show="payload.project.status === 'generating'">Preparing your draft…</span>
                <span x-show="payload.project.status === 'generated' || payload.project.status === 'published'" x-cloak class="text-[var(--primary-text)]">Your draft is ready to customize</span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
