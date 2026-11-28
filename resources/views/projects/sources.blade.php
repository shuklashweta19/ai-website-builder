<x-layout.page-shell title="Reading sources" step="sources" :project="$project">
    <div
        x-data="{
            payload: @js($initialPayload),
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
                    this.errorById[sourceId] = 'Please paste at least a few words of real business info.';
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
                        this.pasteTextById[sourceId] = '';
                        if (!this.payload.all_done) this.startPolling();
                    } else {
                        const data = await res.json().catch(() => ({}));
                        this.errorById[sourceId] = data.message || 'Could not save pasted details.';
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
            badgeClass(status) {
                return {
                    pending: 'bg-slate-100 text-fm-muted',
                    processing: 'bg-fm-primary-soft/70 text-fm-primary',
                    ok: 'bg-emerald-100 text-emerald-800',
                    blocked: 'bg-amber-100 text-amber-800',
                    failed: 'bg-rose-100 text-fm-danger',
                }[status] || 'bg-slate-100 text-fm-muted';
            },
            badgeLabel(status) {
                return {
                    pending: 'Queued',
                    processing: 'Reading…',
                    ok: 'Ready',
                    blocked: 'Blocked',
                    failed: 'Needs attention',
                }[status] || status;
            }
        }"
        class="mx-auto max-w-4xl space-y-6"
    >
        <div class="flex flex-col justify-between gap-4 rounded-xl border border-fm-primary/10 bg-fm-surface p-6 shadow-sm sm:flex-row sm:items-center">
            <div>
                <p class="text-xs font-bold uppercase tracking-wider text-fm-primary">Project workspace</p>
                <h1 class="mt-1 text-2xl font-bold text-fm-text">
                    {{ $project->business_name }}
                    @if ($project->city)
                        <span class="font-normal text-fm-muted">· {{ $project->city }}</span>
                    @endif
                </h1>
                <p class="mt-1 text-xs text-fm-muted">
                    Bookmarkable return link:
                    <code class="rounded bg-fm-bg px-1.5 py-0.5 text-fm-text">/p/{{ $project->token }}</code>
                </p>
            </div>

            <div class="flex flex-wrap items-center gap-2">
                <button
                    type="button"
                    @click="copyProjectLink()"
                    class="min-h-[40px] rounded-xl border border-fm-text/15 bg-white px-3.5 py-2 text-xs font-semibold text-fm-text hover:bg-fm-bg"
                >
                    <span x-show="!copiedTokenUrl">Copy return link</span>
                    <span x-show="copiedTokenUrl" x-cloak class="text-fm-primary">Copied!</span>
                </button>
                <button
                    type="button"
                    @click="fetchStatus()"
                    class="min-h-[40px] rounded-xl border border-fm-primary/25 bg-fm-primary-soft/40 px-3.5 py-2 text-xs font-semibold text-fm-primary hover:bg-fm-primary-soft/70"
                >
                    Refresh now
                </button>
            </div>
        </div>

        <div role="status" aria-live="polite" class="flex flex-wrap items-center justify-between gap-3 rounded-xl border border-fm-primary/15 bg-white px-5 py-3.5 text-sm">
            <div class="flex items-center gap-2.5">
                <template x-if="!payload.all_done">
                    <svg class="h-4 w-4 animate-spin text-fm-primary" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                    </svg>
                </template>
                <span class="font-semibold text-fm-text" x-text="payload.all_done ? 'All sources finished processing.' : 'Reading your sources (updating every 2 seconds)…'"></span>
            </div>

            <div class="flex flex-wrap items-center gap-2 text-xs font-semibold">
                <span class="rounded-full bg-emerald-100 px-2.5 py-1 text-emerald-800" x-text="`${payload.counts.ok} ready`"></span>
                <span x-show="payload.counts.blocked > 0" class="rounded-full bg-amber-100 px-2.5 py-1 text-amber-800" x-text="`${payload.counts.blocked} blocked`"></span>
                <span x-show="payload.counts.failed > 0" class="rounded-full bg-rose-100 px-2.5 py-1 text-fm-danger" x-text="`${payload.counts.failed} failed`"></span>
                <span x-show="(payload.counts.pending + payload.counts.processing) > 0" class="rounded-full bg-fm-primary-soft/70 px-2.5 py-1 text-fm-primary" x-text="`${payload.counts.pending + payload.counts.processing} queued/reading`"></span>
            </div>
        </div>

        <template x-if="payload.counts.total === 0">
            <div class="rounded-xl border border-fm-text/10 bg-white p-8 text-center">
                <p class="text-sm font-semibold text-fm-text">No sources were added yet.</p>
                <p class="mt-1 text-xs text-fm-muted">Go back to Start to upload a brochure/menu or add links.</p>
                <a href="{{ route('projects.create') }}" class="mt-4 inline-flex min-h-[44px] items-center rounded-xl bg-fm-primary px-4 py-2 text-xs font-bold text-white">Start new intake</a>
            </div>
        </template>

        <div class="space-y-3">
            <template x-for="source in payload.sources" :key="source.id">
                <article
                    :class="source.status === 'blocked' ? 'border-amber-300 bg-amber-50/40' : (source.status === 'failed' ? 'border-fm-danger/30 bg-rose-50/40' : 'border-fm-text/10 bg-white')"
                    class="rounded-xl border p-5 shadow-sm transition"
                >
                    <div class="flex flex-col justify-between gap-3 sm:flex-row sm:items-start">
                        <div class="min-w-0 space-y-1">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-md bg-fm-bg px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-fm-primary" x-text="source.type"></span>
                                <h2 class="truncate text-base font-bold text-fm-text" x-text="source.label"></h2>
                                <span :class="badgeClass(source.status)" class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-0.5 text-xs font-semibold">
                                    <svg x-show="source.status === 'processing'" class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                    </svg>
                                    <span x-text="badgeLabel(source.status)"></span>
                                </span>
                            </div>

                            <template x-if="source.url">
                                <p class="truncate text-xs text-fm-muted" x-text="source.url"></p>
                            </template>

                            <template x-if="source.status === 'ok'">
                                <div class="space-y-0.5">
                                    <p class="text-xs font-medium text-fm-muted">
                                        Extracted
                                        <span class="font-bold text-fm-text" x-text="source.facts_count"></span> facts
                                        <span x-show="source.menu_items_count > 0"> · <span class="font-bold text-fm-text" x-text="source.menu_items_count"></span> menu items</span>
                                        <span x-show="source.candidates_count > 0"> · <span class="font-bold text-fm-text" x-text="source.candidates_count"></span> candidates</span>
                                    </p>
                                    <template x-if="source.note">
                                        <p class="text-xs text-fm-muted" x-text="source.note"></p>
                                    </template>
                                </div>
                            </template>

                            <template x-if="source.error">
                                <div class="space-y-0.5">
                                    <p class="text-xs font-medium text-fm-danger" x-text="source.error"></p>
                                    <template x-if="source.error_reason">
                                        <p class="text-[11px] font-medium text-fm-muted" x-text="source.error_reason"></p>
                                    </template>
                                </div>
                            </template>

                            <template x-if="source.raw_text_preview">
                                <p class="mt-2 rounded-lg bg-fm-bg/80 p-2.5 text-xs text-fm-muted" x-text="source.raw_text_preview"></p>
                            </template>
                        </div>

                        <div class="flex shrink-0 flex-col items-end gap-1">
                            <template x-if="source.status === 'failed'">
                                <div class="flex items-center gap-2">
                                    <template x-if="cooldownRemaining(source.id) > 0">
                                        <span
                                            class="text-[11px] font-medium text-fm-muted"
                                            x-text="`Cooldown ${cooldownRemaining(source.id)}s`"
                                        ></span>
                                    </template>
                                    <button
                                        type="button"
                                        @click="retrySource(source.id)"
                                        :disabled="busyById[source.id] === true"
                                        class="min-h-[40px] cursor-pointer rounded-xl bg-rose-600 px-4 py-2 text-xs font-bold text-white shadow-sm transition hover:bg-rose-700 disabled:cursor-wait disabled:opacity-60"
                                    >
                                        <span x-text="busyById[source.id] ? 'Retrying…' : 'Retry'"></span>
                                    </button>
                                </div>
                            </template>
                        </div>
                    </div>

                    <template x-if="source.status === 'blocked' || (source.status === 'failed' && (source.type === 'website' || source.type === 'social'))">
                        <div class="mt-4 rounded-xl border border-fm-text/10 bg-white p-4">
                            <label :for="`paste-${source.id}`" class="block text-xs font-bold text-fm-text">
                                Paste text from this page instead
                            </label>
                            <textarea
                                :id="`paste-${source.id}`"
                                x-model="pasteTextById[source.id]"
                                rows="3"
                                placeholder="Paste your bio, services, pricing, address, or phone number here…"
                                class="mt-2 w-full rounded-xl border border-fm-text/20 px-3 py-2 text-sm text-fm-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-fm-primary"
                            ></textarea>
                            <p x-show="errorById[source.id]" class="mt-1 text-xs font-medium text-fm-danger" x-text="errorById[source.id]"></p>
                            <div class="mt-2.5 flex justify-end">
                                <button
                                    type="button"
                                    @click="submitPaste(source.id)"
                                    :disabled="busyById[source.id]"
                                    class="min-h-[40px] rounded-xl bg-fm-primary px-4 py-2 text-xs font-bold text-white hover:bg-fm-primary/90 disabled:opacity-50"
                                >
                                    Save &amp; extract pasted info
                                </button>
                            </div>
                        </div>
                    </template>
                </article>
            </template>
        </div>

        <div class="flex flex-col items-stretch justify-between gap-3 rounded-xl border border-fm-primary/10 bg-fm-surface p-5 shadow-sm sm:flex-row sm:items-center">
            <a href="{{ route('projects.create') }}" class="text-xs font-semibold text-fm-muted hover:text-fm-text">
                ← Start another project
            </a>

            <div class="flex items-center gap-3">
                <span x-show="!payload.all_done" class="text-xs text-fm-muted">
                    Waiting for queued sources (ensure <code class="rounded bg-fm-bg px-1 py-0.5">php artisan queue:work</code> is running).
                </span>
                <a
                    x-show="payload.all_done"
                    x-cloak
                    href="{{ route('projects.review', $project->token) }}"
                    class="inline-flex min-h-[44px] items-center rounded-xl bg-fm-primary px-5 py-2.5 text-xs font-bold text-white shadow-sm transition hover:bg-fm-primary/90"
                >
                    Review facts →
                </a>
                <button
                    x-show="!payload.all_done"
                    type="button"
                    disabled
                    class="min-h-[44px] cursor-not-allowed rounded-xl bg-fm-primary/40 px-5 py-2.5 text-xs font-bold text-white"
                >
                    Review facts
                </button>
            </div>
        </div>
    </div>
</x-layout.page-shell>
