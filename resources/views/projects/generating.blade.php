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
                        <circle cx="48" cy="48" r="42" fill="#D7F55C" fill-opacity="0.55" />
                        <circle cx="48" cy="48" r="30" fill="#9B5CF6" fill-opacity="0.22" />
                        <rect x="28" y="30" width="40" height="36" rx="12" fill="#4338F0" />
                        <circle cx="40" cy="44" r="4" fill="#D7F55C" />
                        <rect x="36" y="53" width="24" height="5" rx="2.5" fill="#FFFFFF" />
                    </svg>
                </div>
                <span class="badge-ready">Shaping your website</span>
                <h1 class="mt-3 text-3xl font-extrabold text-[#1E1B4B]">Writing only from what you confirmed.</h1>
                <p class="mt-2 max-w-md text-base text-[#6B6A8F]">
                    Putting together <strong>{{ $project->business_name }}</strong> and checking every detail against your confirmed facts…
                </p>
                <div class="mt-6 w-full max-w-sm space-y-2.5">
                    <div class="h-3 w-full animate-pulse rounded-full bg-[#4338F0]/20"></div>
                    <div class="h-3 w-4/5 animate-pulse rounded-full bg-[#D7F55C]/65"></div>
                    <div class="h-3 w-3/5 animate-pulse rounded-full bg-[#9B5CF6]/25"></div>
                </div>
            </section>
        </template>

        {{-- Friendly Error State --}}
        <template x-if="payload.project.status === 'generation_failed'">
            <section role="alert" class="builder-card !border-[#E11D48]/40 bg-rose-50/75 p-8">
                <span class="rounded-full bg-[#E11D48]/15 px-3 py-1 text-[13px] font-semibold text-[#E11D48]">Needs a quick look</span>
                <h1 class="mt-3 text-3xl font-extrabold text-[#1E1B4B]">We couldn’t finish your draft just yet</h1>
                <p class="mt-2 text-base text-[#1E1B4B]" x-text="payload.project.generation_error || 'Something went wrong on our side. Please try again.'"></p>
                <p class="mt-1 text-[13px] font-semibold text-[#6B6A8F]">Everything you confirmed is safely saved.</p>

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
                <div class="flex flex-col justify-between gap-4 border-b border-[#9B5CF6]/15 pb-5 sm:flex-row sm:items-center">
                    <div>
                        <span class="badge-ready">Ready</span>
                        <h1 class="mt-2 text-3xl font-extrabold text-[#1E1B4B]">Your site is ready for a look</h1>
                        <p class="mt-1 text-base text-[#6B6A8F]">
                            {{ $project->business_name }} · Web link: <code class="rounded bg-[#F5F5FF] px-2 py-0.5 text-sm font-semibold text-[#4338F0]">/s/<span x-text="payload.site.slug"></span></code>
                        </p>
                    </div>

                    <div
                        x-data="{ tip: false }"
                        @mouseenter="tip = true"
                        @mouseleave="tip = false"
                        class="relative cursor-help rounded-[20px] border border-[#9B5CF6]/25 bg-[#F5F5FF] px-5 py-3.5 text-center"
                    >
                        <p class="text-[13px] font-bold uppercase tracking-wider text-[#4338F0]">Accuracy</p>
                        <p class="font-['Bricolage_Grotesque'] text-3xl font-extrabold text-[#1E1B4B]"><span x-text="payload.site.trust_score"></span>%</p>
                        <p class="text-[13px] font-semibold text-[#6B6A8F]">every claim checked against your facts</p>

                        <div
                            x-show="tip"
                            x-cloak
                            role="tooltip"
                            class="pointer-events-none absolute right-0 top-full z-20 mt-2 w-64 rounded-2xl border border-[#9B5CF6]/30 bg-white p-3 text-left shadow-xl"
                        >
                            <p class="text-[13px] font-bold text-[#1E1B4B]">How Accuracy works</p>
                            <p class="mt-1 text-[13px] font-semibold text-[#6B6A8F]">Backed by your facts ÷ (Backed by your facts + Needs your check) × 100. Friendly wording never lowers your score.</p>
                        </div>
                    </div>
                </div>

                <div class="grid gap-3 sm:grid-cols-3">
                    <div class="rounded-[20px] bg-[#D7F55C]/45 p-4">
                        <p class="text-[13px] font-semibold text-[#1E1B4B]">Backed by your facts</p>
                        <p class="mt-1 font-['Bricolage_Grotesque'] text-2xl font-extrabold text-[#1E1B4B]" x-text="payload.site.verified_count"></p>
                    </div>
                    <div class="rounded-[20px] border border-[#9B5CF6]/20 bg-[#F5F5FF] p-4">
                        <p class="text-[13px] font-semibold text-[#1E1B4B]">Friendly wording</p>
                        <p class="mt-1 font-['Bricolage_Grotesque'] text-2xl font-extrabold text-[#1E1B4B]" x-text="payload.site.wording_count"></p>
                    </div>
                    <div class="rounded-[20px] border border-[#F59E0B]/40 bg-amber-50/70 p-4">
                        <p class="text-[13px] font-semibold text-amber-950">Needs your check</p>
                        <p class="mt-1 font-['Bricolage_Grotesque'] text-2xl font-extrabold text-amber-950" x-text="payload.site.unsupported_count"></p>
                    </div>
                </div>

                <div>
                    <h2 class="text-xl font-extrabold text-[#1E1B4B]">Sections on your page (<span x-text="payload.site.sections.length"></span>)</h2>
                    <p class="mt-0.5 text-[13px] font-semibold text-[#6B6A8F]">Only sections backed by details you confirmed were created.</p>
                    <ul class="mt-3 grid gap-2 sm:grid-cols-2">
                        <template x-for="sec in payload.site.sections" :key="sec.id">
                            <li class="flex items-center justify-between rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/60 px-4 py-2.5 text-sm">
                                <span class="font-bold text-[#1E1B4B]" x-text="sec.label"></span>
                                <span class="text-[13px] font-semibold text-[#6B6A8F]"><span x-text="sec.sentences_count"></span> line(s)</span>
                            </li>
                        </template>
                    </ul>
                </div>

                <div class="flex justify-start border-t border-[#9B5CF6]/15 pt-4">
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
                <span x-show="payload.project.status === 'generated' || payload.project.status === 'published'" x-cloak class="text-[#4338F0]">Your draft is ready to customize</span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
