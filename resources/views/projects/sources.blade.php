<x-layout.page-shell title="Getting to know your business" step="sources" :project="$project" :decor="true">
    <div
        x-data="{
            payload: @js($initialPayload),
            displayedOk: @js($initialPayload['counts']['ok']),
            displayedReading: @js($initialPayload['counts']['pending'] + $initialPayload['counts']['processing']),
            displayedIssues: @js($initialPayload['counts']['blocked'] + $initialPayload['counts']['failed']),
            pollTimer: null,
            cooldownTimer: null,
            nowMs: Date.now(),
            cooldownUntilById: {},
            isPolling: false,
            copiedTokenUrl: false,
            pasteTextById: {},
            busyById: {},
            errorById: {},
            statusUrl: @js(route('projects.sources.status', $project->token)),
            csrfToken: document.querySelector('meta[name=csrf-token]').getAttribute('content'),
            init() {
                this.syncCooldowns();
                this.startCooldownTicker();
                if (!this.payload.all_done) {
                    this.startPolling();
                }
            },
            animateCounters(counts) {
                const step = (prop, target) => {
                    const current = this[prop];
                    if (current === target) return;
                    this[prop] = current < target ? current + 1 : current - 1;
                    setTimeout(() => step(prop, target), 45);
                };
                step('displayedOk', counts.ok || 0);
                step('displayedReading', (counts.pending || 0) + (counts.processing || 0));
                step('displayedIssues', (counts.blocked || 0) + (counts.failed || 0));
            },
            syncCooldowns() {
                const now = Date.now();
                for (const src of (this.payload.sources || [])) {
                    if (src.status === 'failed' && src.retry_cooldown_seconds > 0 && !this.cooldownUntilById[src.id]) {
                        this.cooldownUntilById[src.id] = now + (src.retry_cooldown_seconds * 1000);
                    } else if (src.status !== 'failed') {
                        delete this.cooldownUntilById[src.id];
                    }
                }
            },
            cooldownRemaining(sourceId) {
                const until = this.cooldownUntilById[sourceId];
                if (!until) return 0;
                return Math.max(0, Math.ceil((until - this.nowMs) / 1000));
            },
            startCooldownTicker() {
                if (this.cooldownTimer) return;
                this.cooldownTimer = setInterval(() => {
                    this.nowMs = Date.now();
                }, 1000);
            },
            startPolling() {
                if (this.pollTimer) return;
                this.isPolling = true;
                this.pollTimer = setInterval(() => this.fetchStatus(), 2000);
            },
            stopPolling() {
                if (this.pollTimer) {
                    clearInterval(this.pollTimer);
                    this.pollTimer = null;
                }
                this.isPolling = false;
            },
            async fetchStatus() {
                try {
                    const res = await fetch(this.statusUrl, {
                        headers: { 'Accept': 'application/json' },
                    });
                    if (!res.ok) return;
                    this.payload = await res.json();
                    this.animateCounters(this.payload.counts || {});
                    this.syncCooldowns();
                    if (this.payload.all_done) {
                        this.stopPolling();
                    }
                } catch (e) {
                    // Keep polling silently on transient network hiccup
                }
            },
            async retrySource(sourceId) {
                this.busyById[sourceId] = true;
                this.errorById[sourceId] = '';
                this.cooldownUntilById[sourceId] = Date.now() + 5000;
                try {
                    const res = await fetch(`/p/${this.payload.project.token}/sources/${sourceId}/retry`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                    });
                    if (res.ok) {
                        this.payload = await res.json();
                        this.animateCounters(this.payload.counts || {});
                        this.syncCooldowns();
                        if (!this.payload.all_done) this.startPolling();
                    }
                } finally {
                    this.busyById[sourceId] = false;
                }
            },
            async submitPaste(sourceId) {
                const text = (this.pasteTextById[sourceId] || '').trim();
                if (text.length < 5) {
                    this.errorById[sourceId] = 'Please paste at least a few words about your business.';
                    return;
                }
                this.busyById[sourceId] = true;
                this.errorById[sourceId] = '';
                try {
                    const res = await fetch(`/p/${this.payload.project.token}/sources/${sourceId}/paste`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify({ raw_text: text }),
                    });
                    if (res.ok) {
                        this.payload = await res.json();
                        this.animateCounters(this.payload.counts || {});
                        this.pasteTextById[sourceId] = '';
                        if (!this.payload.all_done) this.startPolling();
                    } else {
                        const data = await res.json().catch(() => ({}));
                        this.errorById[sourceId] = data.message || 'Could not save what you pasted. Please try again.';
                    }
                } finally {
                    this.busyById[sourceId] = false;
                }
            },
            copyProjectLink() {
                navigator.clipboard?.writeText(window.location.href);
                this.copiedTokenUrl = true;
                setTimeout(() => { this.copiedTokenUrl = false; }, 2000);
            },
            badgeClass(status, skipped = false) {
                if (skipped) {
                    return 'border border-[#9B5CF6]/30 bg-[#F5F5FF] text-[#6B6A8F]';
                }
                return {
                    pending: 'bg-[#F5F5FF] text-[#6B6A8F]',
                    processing: 'bg-[#4338F0]/15 text-[#4338F0]',
                    ok: 'bg-[#D7F55C] text-[#1E1B4B]',
                    blocked: 'bg-[#F59E0B]/20 text-amber-950',
                    failed: 'bg-[#E11D48]/15 text-[#E11D48]',
                }[status] || 'bg-[#F5F5FF] text-[#6B6A8F]';
            },
            badgeLabel(status, skipped = false) {
                if (skipped) return 'Skipped';
                return {
                    pending: 'Waiting',
                    processing: 'Reading…',
                    ok: 'Ready',
                    blocked: 'Needs a quick look',
                    failed: 'Needs a quick look',
                }[status] || status;
            }
        }"
        class="space-y-6"
    >
        {{-- One big headline + one line of instruction --}}
        <div class="builder-card p-6 sm:p-8">
            <div class="flex flex-col justify-between gap-4 sm:flex-row sm:items-center">
                <div class="min-w-0">
                    <p class="text-[13px] font-semibold uppercase tracking-wider text-[#4338F0]">{{ $project->business_name }}@if ($project->city) · {{ $project->city }}@endif</p>
                    <h1 class="mt-1 text-3xl font-extrabold text-[#1E1B4B] sm:text-4xl">
                        Getting to know your business
                    </h1>
                    <p class="mt-1.5 text-base text-[#6B6A8F]">
                        We're reading everything you shared so your website starts with real facts.
                    </p>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="copyProjectLink()"
                        title="Copy your private bookmark link to come back later"
                        class="btn-secondary !min-h-[40px] !text-xs"
                    >
                        <span x-show="!copiedTokenUrl">Copy return link</span>
                        <span x-show="copiedTokenUrl" x-cloak class="text-[#4338F0]">✓ Copied!</span>
                    </button>
                    <button
                        type="button"
                        @click="fetchStatus()"
                        title="Check status right now"
                        aria-label="Refresh reading progress"
                        class="flex h-10 w-10 items-center justify-center rounded-full border border-[#4338F0]/30 bg-white text-[#4338F0] transition hover:bg-[#F5F5FF]"
                    >
                        <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2.2">
                            <path d="M23 4v6h-6" />
                            <path d="M1 20v-6h6" />
                            <path d="M3.51 9a9 9 0 0114.85-3.36L23 10M1 14l4.64 4.36A9 9 0 0020.49 15" />
                        </svg>
                    </button>
                </div>
            </div>
        </div>

        {{-- Live Progress Bar with Animated Counters --}}
        <div role="status" aria-live="polite" class="builder-card flex flex-wrap items-center justify-between gap-4 px-5 py-4">
            <div class="flex items-center gap-3">
                <template x-if="!payload.all_done">
                    <svg class="animate-pulse-shape h-8 w-8 shrink-0" viewBox="0 0 40 40" fill="none" aria-hidden="true">
                        <circle cx="20" cy="20" r="17" fill="#D7F55C" />
                        <circle cx="20" cy="20" r="9" fill="#4338F0" />
                    </svg>
                </template>
                <span class="text-sm font-bold text-[#1E1B4B]" x-text="payload.all_done ? 'All finished! Ready for your review.' : 'Reading what you shared — this takes just a moment…'"></span>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-[13px] font-semibold">
                <span class="badge-ready">
                    <span x-text="displayedOk"></span> ready
                </span>
                <span x-show="displayedIssues > 0" class="rounded-full bg-[#F59E0B]/20 px-3 py-1 text-amber-950">
                    <span x-text="displayedIssues"></span> need a quick look
                </span>
                <span x-show="displayedReading > 0" class="rounded-full bg-[#4338F0]/15 px-3 py-1 text-[#4338F0]">
                    <span x-text="displayedReading"></span> reading
                </span>
            </div>
        </div>

        {{-- Empty State with Animated SVG --}}
        <template x-if="payload.counts.total === 0">
            <div class="builder-card flex flex-col items-center p-10 text-center">
                <svg class="animate-pulse-shape mb-4 h-20 w-20" viewBox="0 0 80 80" fill="none" aria-hidden="true">
                    <circle cx="40" cy="40" r="32" fill="#D7F55C" fill-opacity="0.6" />
                    <rect x="22" y="24" width="36" height="32" rx="10" fill="#FFFFFF" stroke="#4338F0" stroke-width="2.5" />
                    <circle cx="40" cy="40" r="6" fill="#4338F0" />
                </svg>
                <h2 class="text-xl font-bold text-[#1E1B4B]">No links or files were shared yet</h2>
                <p class="mt-1 text-sm text-[#6B6A8F]">Go back to add a menu, photo, or link — or head straight to type details yourself.</p>
            </div>
        </template>

        {{-- 2-column grid on desktop, 1 column on mobile --}}
        <div class="grid grid-cols-1 gap-4 md:grid-cols-2">
            <template x-for="source in payload.sources" :key="source.id">
                <article
                    :class="source.status === 'blocked' ? '!border-[#F59E0B]/60 bg-amber-50/40' : (source.status === 'failed' ? '!border-[#E11D48]/45 bg-rose-50/40' : '')"
                    class="builder-card builder-card-hover min-w-0 p-5"
                >
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                        <div class="min-w-0 flex-1 space-y-2">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-full bg-[#F5F5FF] px-2.5 py-0.5 text-[12px] font-bold uppercase tracking-wide text-[#4338F0]" x-text="source.type"></span>
                                <h3 class="truncate text-lg font-bold text-[#1E1B4B]" x-text="source.label"></h3>
                                <span :class="badgeClass(source.status, source.skipped)" class="inline-flex items-center gap-1.5 rounded-full px-3 py-0.5 text-[13px] font-semibold">
                                    <span x-show="source.status === 'processing'" class="h-2 w-2 animate-ping rounded-full bg-[#4338F0]"></span>
                                    <span x-text="badgeLabel(source.status, source.skipped)"></span>
                                </span>
                            </div>

                            <template x-if="source.url">
                                <p class="truncate text-[13px] font-semibold text-[#6B6A8F]" x-text="source.url"></p>
                            </template>

                            <template x-if="source.status === 'ok'">
                                <div class="space-y-1.5">
                                    <p x-show="!source.skipped" class="text-[13px] font-semibold text-[#6B6A8F]">
                                        Found
                                        <span class="font-bold text-[#1E1B4B]" x-text="source.facts_count"></span> facts
                                        <span x-show="source.menu_items_count > 0"> · <span class="font-bold text-[#1E1B4B]" x-text="source.menu_items_count"></span> menu items</span>
                                        <span x-show="source.candidates_count > 0"> · <span class="font-bold text-[#1E1B4B]" x-text="source.candidates_count"></span> listings</span>
                                    </p>
                                    <template x-if="source.note">
                                        <p class="rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF] px-3.5 py-2 text-[13px] font-semibold text-[#1E1B4B]" x-text="source.note"></p>
                                    </template>
                                </div>
                            </template>

                            <template x-if="source.error">
                                <div class="space-y-0.5">
                                    <p class="text-sm font-semibold leading-relaxed" :class="source.status === 'blocked' ? 'text-amber-950' : 'text-[#E11D48]'" x-text="source.error"></p>
                                    <template x-if="source.error_reason">
                                        <p class="text-[13px] font-semibold text-[#6B6A8F]" x-text="source.error_reason"></p>
                                    </template>
                                </div>
                            </template>

                            <template x-if="source.raw_text_preview">
                                <p class="mt-2 break-words rounded-2xl bg-[#F5F5FF]/85 p-3 text-[13px] font-semibold text-[#6B6A8F]" x-text="source.raw_text_preview"></p>
                            </template>
                        </div>

                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <template x-if="source.status === 'failed'">
                                <div class="flex items-center gap-2">
                                    <template x-if="cooldownRemaining(source.id) > 0">
                                        <span class="text-[13px] font-semibold text-[#6B6A8F]" x-text="`Wait ${cooldownRemaining(source.id)}s`"></span>
                                    </template>
                                    <button
                                        type="button"
                                        @click="retrySource(source.id)"
                                        :disabled="busyById[source.id] === true"
                                        class="btn-primary !min-h-[40px] !py-1.5 !pl-4 !pr-2 text-xs"
                                    >
                                        <span x-text="busyById[source.id] ? 'Trying…' : 'Retry'"></span>
                                        <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <template x-if="source.status === 'blocked' || (source.status === 'failed' && (source.type === 'website' || source.type === 'social' || source.type === 'pdf' || source.type === 'image'))">
                        <div class="mt-4 rounded-2xl border border-[#9B5CF6]/20 bg-white p-4">
                            <label :for="`paste-${source.id}`" class="block text-[13px] font-semibold text-[#1E1B4B]">
                                <span x-text="source.type === 'social' ? 'Paste your bio or page info below' : 'Or type details from this item'"></span>
                            </label>
                            <textarea
                                :id="`paste-${source.id}`"
                                x-model="pasteTextById[source.id]"
                                rows="3"
                                placeholder="Paste your bio, services, pricing, address, or phone number here…"
                                class="mt-2 w-full rounded-2xl border border-[#9B5CF6]/35 px-3.5 py-2 text-sm text-[#1E1B4B] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#4338F0]"
                            ></textarea>
                            <p x-show="errorById[source.id]" class="mt-1 text-[13px] font-semibold text-[#E11D48]" x-text="errorById[source.id]"></p>
                            <div class="mt-2.5 flex justify-end">
                                <button
                                    type="button"
                                    @click="submitPaste(source.id)"
                                    :disabled="busyById[source.id]"
                                    class="btn-primary !min-h-[40px] !py-1.5 !pl-4 !pr-2 text-xs"
                                >
                                    <span>Save details</span>
                                    <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
                                </button>
                            </div>
                        </div>
                    </template>
                </article>
            </template>
        </div>

        <x-layout.step-footer
            :backHref="route('projects.create')"
            backLabel="Back to Start"
            nextLabel="Check what we found"
            :nextHref="route('projects.review', $project->token)"
            nextDisabledExpr="!payload.all_done"
            nextTooltipExpr="'Still reading your sources — please wait a few seconds.'"
        >
            <x-slot:status>
                <span x-show="!payload.all_done">Next unlocks when reading finishes</span>
                <span x-show="payload.all_done" x-cloak class="text-[#4338F0]">Ready to review your facts</span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
