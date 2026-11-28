<x-layout.page-shell title="Website Editor" step="editor" :project="$project">
    <div
        x-data="{
            sections: @js($initialSections),
            summary: @js($summary),
            audits: @js($initialAudits),
            selectedId: @js($initialSections[0]['id'] ?? null),
            previewMode: 'desktop',
            trustMode: false,
            mobileTab: 'preview',
            previewPaneWidth: 500,
            previewScale: 0.4,
            saveState: 'saved',
            saveError: '',
            instruction: '',
            regenerating: false,
            previewBust: Date.now(),
            token: @js($project->token),
            csrfToken: document.querySelector('meta[name=csrf-token]').getAttribute('content'),
            init() {
                const measure = () => {
                    const el = this.$refs.previewViewport;
                    if (el && el.clientWidth > 0) {
                        this.previewPaneWidth = el.clientWidth;
                        this.previewScale = Math.min(1, el.clientWidth / 1280);
                    }
                };
                this.$nextTick(measure);
                if (typeof ResizeObserver !== 'undefined') {
                    const observer = new ResizeObserver(measure);
                    this.$nextTick(() => {
                        if (this.$refs.previewViewport) observer.observe(this.$refs.previewViewport);
                    });
                } else {
                    window.addEventListener('resize', measure);
                }
            },
            get desktopFrameHeight() {
                return Math.max(760, Math.round(640 / Math.max(0.25, this.previewScale)));
            },
            get mobileScale() {
                return Math.min(1, Math.max(0.5, this.previewPaneWidth / 390));
            },
            get currentSection() {
                return this.sections.find((s) => s.id === this.selectedId) || this.sections[0] || null;
            },
            get previewUrl() {
                return `/p/${this.token}/preview?trust=${this.trustMode ? 1 : 0}&v=${this.previewBust}`;
            },
            refreshPreview() {
                this.previewBust = Date.now();
            },
            applyResponse(data) {
                if (data.summary) this.summary = data.summary;
                if (data.sections) this.sections = data.sections;
                if (data.audits) this.audits = data.audits;
                this.refreshPreview();
            },
            async recheckAll() {
                this.saveState = 'saving';
                this.saveError = '';
                try {
                    const res = await fetch(`/p/${this.token}/editor/recheck`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not recheck claims.');
                    this.applyResponse(data);
                    this.saveState = 'saved';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveError = e.message;
                }
            },
            async toggleVisibility(section) {
                this.saveState = 'saving';
                this.saveError = '';
                const nextVisible = !section.visible;
                try {
                    const res = await fetch(`/p/${this.token}/editor/sections/${section.id}/visibility`, {
                        method: 'PATCH',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify({ visible: nextVisible }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not update visibility.');
                    this.applyResponse(data);
                    this.saveState = 'saved';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveError = e.message;
                }
            },
            async saveCurrentSection() {
                const sec = this.currentSection;
                if (!sec) return;
                this.saveState = 'saving';
                this.saveError = '';
                try {
                    const res = await fetch(`/p/${this.token}/editor/sections/${sec.id}`, {
                        method: 'PATCH',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify({ content: sec.content }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not save section.');
                    this.applyResponse(data);
                    this.saveState = 'saved';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveError = e.message;
                }
            },
            async regenerateCurrentSection() {
                const sec = this.currentSection;
                if (!sec) return;
                this.regenerating = true;
                this.saveState = 'saving';
                this.saveError = '';
                try {
                    const res = await fetch(`/p/${this.token}/editor/sections/${sec.id}/regenerate`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify({ instruction: this.instruction }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not regenerate section.');
                    this.applyResponse(data);
                    this.instruction = '';
                    this.saveState = 'saved';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveError = e.message;
                } finally {
                    this.regenerating = false;
                }
            },
            async confirmSentence(index) {
                const sec = this.currentSection;
                if (!sec) return;
                this.saveState = 'saving';
                this.saveError = '';
                try {
                    const res = await fetch(`/p/${this.token}/editor/sections/${sec.id}/sentences/${index}/confirm`, {
                        method: 'POST',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not confirm sentence.');
                    this.applyResponse(data);
                    this.saveState = 'saved';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveError = e.message;
                }
            },
            async removeSentence(index) {
                const sec = this.currentSection;
                if (!sec) return;
                this.saveState = 'saving';
                this.saveError = '';
                try {
                    const res = await fetch(`/p/${this.token}/editor/sections/${sec.id}/sentences/${index}`, {
                        method: 'DELETE',
                        headers: {
                            'Accept': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not remove sentence.');
                    this.applyResponse(data);
                    this.saveState = 'saved';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveError = e.message;
                }
            },
            hasUnsupported(sec) {
                return (sec.content?.sentences || []).some((s) => s.status === 'unsupported');
            },
            sentenceBadgeClass(status) {
                return {
                    verified: 'bg-emerald-100 text-emerald-800',
                    wording: 'bg-amber-100 text-amber-800',
                    unsupported: 'bg-rose-100 text-fm-danger',
                }[status] || 'bg-slate-100 text-fm-muted';
            }
        }"
        class="-mx-2 space-y-4 sm:mx-0"
    >
        {{-- Top Editor Bar: FactCheckBanner + Preview Controls + SaveIndicator --}}
        <div class="flex flex-col justify-between gap-3 rounded-xl border border-fm-primary/15 bg-fm-surface p-4 shadow-sm lg:flex-row lg:items-center">
            <div class="flex flex-wrap items-center gap-3">
                <div>
                    <h1 class="text-lg font-bold text-fm-text">{{ $project->business_name }}</h1>
                    <div class="mt-0.5 flex flex-wrap items-center gap-2 text-xs">
                        <span class="inline-flex items-center gap-1 rounded-full bg-fm-primary-soft px-2.5 py-0.5 font-bold text-fm-primary">
                            Trust Score: <span x-text="summary.trust_score"></span>%
                        </span>
                        <span class="text-emerald-700 font-semibold"><span x-text="summary.verified_count"></span> verified</span>
                        <span class="text-amber-700 font-semibold"><span x-text="summary.wording_count"></span> wording</span>
                        <span x-show="summary.unsupported_count > 0" class="text-fm-danger font-bold">
                            <span x-text="summary.unsupported_count"></span> unsupported
                        </span>
                    </div>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                {{-- Save Indicator --}}
                <span role="status" aria-live="polite" class="text-xs font-semibold">
                    <span x-show="saveState === 'saving'" class="text-fm-primary">Saving…</span>
                    <span x-show="saveState === 'saved'" class="text-fm-muted">Saved</span>
                    <span x-show="saveState === 'error'" class="text-fm-danger" x-text="saveError || 'Save failed'"></span>
                </span>

                {{-- Trust View Toggle --}}
                <button
                    type="button"
                    @click="trustMode = !trustMode; refreshPreview()"
                    :aria-pressed="trustMode"
                    :class="trustMode ? 'border-fm-primary bg-fm-primary text-white' : 'border-fm-text/20 bg-white text-fm-text hover:bg-fm-bg'"
                    class="min-h-[38px] rounded-xl border px-3 py-1.5 text-xs font-bold transition"
                >
                    <span x-text="trustMode ? 'Trust view: ON' : 'Trust view: OFF'"></span>
                </button>

                {{-- Desktop / Mobile Preview Toggle --}}
                <div class="inline-flex rounded-xl border border-fm-text/15 bg-fm-bg p-0.5 text-xs font-bold" role="group" aria-label="Preview viewport">
                    <button
                        type="button"
                        @click="previewMode = 'desktop'"
                        :class="previewMode === 'desktop' ? 'bg-white text-fm-primary shadow-sm' : 'text-fm-muted hover:text-fm-text'"
                        class="rounded-lg px-3 py-1.5 transition"
                    >
                        Desktop
                    </button>
                    <button
                        type="button"
                        @click="previewMode = 'mobile'"
                        :class="previewMode === 'mobile' ? 'bg-white text-fm-primary shadow-sm' : 'text-fm-muted hover:text-fm-text'"
                        class="rounded-lg px-3 py-1.5 transition"
                    >
                        Mobile
                    </button>
                </div>

                @if ($site->published_at)
                    <a
                        href="{{ route('projects.published', $project->token) }}"
                        class="inline-flex min-h-[38px] items-center rounded-xl border border-emerald-300 bg-emerald-50 px-3 py-1.5 text-xs font-bold text-emerald-800 hover:bg-emerald-100"
                    >
                        Launch Kit ↗
                    </a>
                @endif

                <form action="{{ route('projects.publish', $project->token) }}" method="POST">
                    @csrf
                    <button
                        type="submit"
                        class="min-h-[38px] rounded-xl bg-fm-primary px-4 py-1.5 text-xs font-bold text-white shadow-sm hover:bg-fm-primary/90"
                    >
                        {{ $site->published_at ? 'Republish' : 'Publish website →' }}
                    </button>
                </form>
            </div>
        </div>

        {{-- Trust View Drawer: Full Trust Receipts breakdown + Audit History --}}
        <section
            x-show="trustMode"
            x-cloak
            aria-label="Trust Receipts verification breakdown"
            class="space-y-4 rounded-xl border border-fm-primary/20 bg-white p-4 shadow-sm sm:p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-fm-text/10 pb-3">
                <div>
                    <h2 class="text-sm font-bold text-fm-text">Trust Receipts Verification Report</h2>
                    <p class="text-xs text-fm-muted">
                        Trust Score = Verified (<span x-text="summary.verified_count"></span>) / [Verified + Unsupported (<span x-text="summary.unsupported_count"></span>)] × 100 = <strong class="text-fm-primary"><span x-text="summary.trust_score"></span>%</strong>.
                        Marketing wording (<span x-text="summary.wording_count"></span>) is tracked separately.
                    </p>
                </div>
                <button
                    type="button"
                    @click="recheckAll()"
                    class="min-h-[36px] rounded-xl border border-fm-primary/30 bg-fm-primary-soft/50 px-3 py-1.5 text-xs font-bold text-fm-primary hover:bg-fm-primary-soft"
                >
                    Re-verify all claims
                </button>
            </div>

            <template x-if="summary.field_warnings && summary.field_warnings.length > 0">
                <div class="rounded-xl border border-fm-danger/30 bg-rose-50/70 p-3 text-xs text-fm-danger">
                    <p class="font-bold">Unverified numbers/claims detected in structured section fields:</p>
                    <ul class="mt-1 list-disc pl-5">
                        <template x-for="(fw, i) in summary.field_warnings" :key="i">
                            <li>
                                <strong x-text="`${fw.section_type}.${fw.field}`"></strong>:
                                “<span x-text="fw.value"></span>” (unmatched: <span x-text="(fw.unmatched_tokens || []).join(', ')"></span>)
                            </li>
                        </template>
                    </ul>
                </div>
            </template>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-fm-muted">Sentence verification across sections</h3>
                    <div class="max-h-60 space-y-2 overflow-y-auto pr-1">
                        <template x-for="sec in sections" :key="`tv-${sec.id}`">
                            <template x-for="(sent, sIdx) in (sec.content?.sentences || [])" :key="`tv-${sec.id}-${sIdx}`">
                                <div class="rounded-xl border border-fm-text/10 bg-fm-bg/50 p-2.5 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span :class="sentenceBadgeClass(sent.status)" class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase" x-text="sent.status"></span>
                                            <span class="font-bold text-fm-text" x-text="sec.label"></span>
                                        </div>
                                        <template x-if="sent.status === 'unsupported'">
                                            <div class="flex items-center gap-1.5">
                                                <button type="button" @click="selectedId = sec.id; removeSentence(sIdx)" class="text-[11px] font-semibold text-fm-danger hover:underline">Remove</button>
                                                <button type="button" @click="selectedId = sec.id; confirmSentence(sIdx)" class="rounded bg-fm-primary px-2 py-0.5 text-[11px] font-bold text-white">I confirm this</button>
                                            </div>
                                        </template>
                                    </div>
                                    <p class="mt-1 text-fm-text" x-text="sent.text"></p>
                                    <p x-show="sent.unmatched_tokens && sent.unmatched_tokens.length > 0" class="mt-0.5 text-[11px] font-semibold text-fm-danger">
                                        Unmatched claims: <span x-text="(sent.unmatched_tokens || []).join(', ')"></span>
                                    </p>
                                </div>
                            </template>
                        </template>
                    </div>
                </div>

                <div class="space-y-2">
                    <h3 class="text-xs font-bold uppercase tracking-wider text-fm-muted">Fact &amp; Verification Audit History</h3>
                    <div class="max-h-60 divide-y divide-fm-text/10 overflow-y-auto rounded-xl border border-fm-text/10 bg-fm-bg/40 px-3">
                        <template x-for="audit in audits" :key="audit.id">
                            <div class="py-2 text-xs">
                                <div class="flex items-center justify-between gap-2">
                                    <span class="rounded bg-white px-1.5 py-0.5 text-[10px] font-bold uppercase text-fm-primary" x-text="audit.action"></span>
                                    <span class="text-[10px] text-fm-muted" x-text="`by ${audit.by} · ${audit.created_at}`"></span>
                                </div>
                                <p class="mt-1 text-fm-text break-words" x-text="audit.new_value || audit.old_value"></p>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>

        {{-- Mobile Pane Tabs --}}
        <div class="grid grid-cols-3 gap-1 rounded-xl border border-fm-text/10 bg-white p-1 text-xs font-bold lg:hidden" role="tablist">
            <button type="button" @click="mobileTab = 'sections'" :class="mobileTab === 'sections' ? 'bg-fm-primary text-white' : 'text-fm-muted'" class="rounded-lg py-2">Sections</button>
            <button type="button" @click="mobileTab = 'preview'" :class="mobileTab === 'preview' ? 'bg-fm-primary text-white' : 'text-fm-muted'" class="rounded-lg py-2">Preview</button>
            <button type="button" @click="mobileTab = 'edit'" :class="mobileTab === 'edit' ? 'bg-fm-primary text-white' : 'text-fm-muted'" class="rounded-lg py-2">Edit</button>
        </div>

        {{-- Three-Pane Editor Grid --}}
        <div class="grid gap-4 lg:grid-cols-12">
            {{-- Left Pane: SectionList --}}
            <aside
                :class="mobileTab === 'sections' ? 'block' : 'hidden lg:block'"
                class="rounded-xl border border-fm-primary/10 bg-fm-surface p-3 shadow-sm lg:col-span-3"
                aria-label="Website sections"
            >
                <div class="mb-2 flex items-center justify-between px-1">
                    <h2 class="text-xs font-bold uppercase tracking-wider text-fm-muted">Sections</h2>
                    <span class="text-[11px] text-fm-muted" x-text="`${sections.filter(s => s.visible).length}/${sections.length} visible`"></span>
                </div>

                <ul class="space-y-1.5">
                    <template x-for="sec in sections" :key="sec.id">
                        <li
                            :class="selectedId === sec.id ? 'border-fm-primary bg-fm-primary-soft/45' : 'border-transparent hover:bg-fm-bg'"
                            class="flex items-center justify-between gap-2 rounded-xl border px-2.5 py-2 transition"
                        >
                            <button
                                type="button"
                                @click="selectedId = sec.id; mobileTab = 'edit'"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left"
                            >
                                <span
                                    :class="hasUnsupported(sec) ? 'bg-fm-danger' : (sec.visible ? 'bg-fm-primary' : 'bg-fm-muted/35')"
                                    class="h-2 w-2 shrink-0 rounded-full"
                                ></span>
                                <span
                                    :class="sec.visible ? 'text-fm-text font-semibold' : 'text-fm-muted line-through'"
                                    class="truncate text-xs"
                                    x-text="sec.label"
                                ></span>
                            </button>

                            <button
                                type="button"
                                @click="toggleVisibility(sec)"
                                :aria-label="sec.visible ? `Hide ${sec.label}` : `Show ${sec.label}`"
                                :title="sec.visible ? 'Hide section' : 'Show section'"
                                :class="sec.visible ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-fm-muted'"
                                class="shrink-0 rounded-lg px-2 py-1 text-[10px] font-bold"
                                x-text="sec.visible ? 'Shown' : 'Hidden'"
                            ></button>
                        </li>
                    </template>
                </ul>
            </aside>

            {{-- Center Pane: Live PreviewFrame --}}
            <section
                :class="mobileTab === 'preview' ? 'block' : 'hidden lg:block'"
                class="rounded-xl border border-fm-primary/10 bg-fm-bg p-3 shadow-sm lg:col-span-5"
                aria-label="Live website preview"
            >
                <div class="mb-2 flex items-center justify-between px-1 text-[11px] text-fm-muted">
                    <span>Live Preview (<span x-text="previewMode === 'desktop' ? 'Desktop 1280px' : 'Mobile 390px'"></span>)</span>
                    <a :href="previewUrl" target="_blank" rel="noopener noreferrer" class="font-semibold text-fm-primary hover:underline">Open preview tab ↗</a>
                </div>

                <div x-ref="previewViewport" class="flex h-[640px] justify-center overflow-hidden rounded-xl border border-fm-text/15 bg-slate-100/70">
                    <div
                        class="relative overflow-hidden bg-white transition-all duration-200"
                        :class="previewMode === 'mobile' ? 'border-x border-fm-text/15 shadow-md' : 'w-full'"
                        :style="previewMode === 'desktop'
                            ? `width: 100%; height: 640px;`
                            : `width: ${Math.round(390 * mobileScale)}px; height: 640px;`"
                    >
                        <iframe
                            :src="previewUrl"
                            title="Fresh Minimal live website preview"
                            :data-preview-mode="previewMode"
                            :width="previewMode === 'desktop' ? 1280 : 390"
                            :style="previewMode === 'desktop'
                                ? `width: 1280px; height: ${desktopFrameHeight}px; transform: scale(${previewScale}); transform-origin: top left;`
                                : `width: 390px; height: ${Math.round(640 / mobileScale)}px; transform: scale(${mobileScale}); transform-origin: top left;`"
                            class="border-0 bg-white"
                        ></iframe>
                    </div>
                </div>
            </section>

            {{-- Right Pane: Inspector + Regenerate + ProvenancePanel --}}
            <aside
                :class="mobileTab === 'edit' ? 'block' : 'hidden lg:block'"
                class="space-y-4 lg:col-span-4"
                aria-label="Section inspector"
            >
                <template x-if="currentSection">
                    <div class="space-y-4">
                        {{-- Section Editor Card --}}
                        <div class="rounded-xl border border-fm-primary/10 bg-fm-surface p-4 shadow-sm space-y-4">
                            <div class="flex items-center justify-between border-b border-fm-text/10 pb-3">
                                <div>
                                    <p class="text-[11px] font-bold uppercase tracking-wider text-fm-primary">Editing section</p>
                                    <h2 class="text-base font-bold text-fm-text" x-text="currentSection.label"></h2>
                                </div>
                                <span
                                    :class="currentSection.visible ? 'bg-emerald-100 text-emerald-800' : 'bg-slate-100 text-fm-muted'"
                                    class="rounded-full px-2.5 py-0.5 text-[11px] font-bold"
                                    x-text="currentSection.visible ? 'Visible' : 'Hidden'"
                                ></span>
                            </div>

                            {{-- Dynamic Section Fields --}}
                            <div class="space-y-3">
                                <template x-if="'brand_name' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Brand name</label>
                                        <input type="text" x-model="currentSection.content.brand_name" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="'headline' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Headline</label>
                                        <input type="text" x-model="currentSection.content.headline" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="'tagline' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Tagline</label>
                                        <input type="text" x-model="currentSection.content.tagline" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="'heading' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Section heading</label>
                                        <input type="text" x-model="currentSection.content.heading" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="'hours' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Hours</label>
                                        <input type="text" x-model="currentSection.content.hours" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="'address' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Address</label>
                                        <textarea x-model="currentSection.content.address" rows="2" class="mt-1 w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm"></textarea>
                                    </div>
                                </template>

                                <template x-if="'phone' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Phone</label>
                                        <input type="text" x-model="currentSection.content.phone" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="'whatsapp' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">WhatsApp</label>
                                        <input type="text" x-model="currentSection.content.whatsapp" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="'email' in currentSection.content">
                                    <div>
                                        <label class="block text-xs font-semibold text-fm-text">Email</label>
                                        <input type="email" x-model="currentSection.content.email" class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="currentSection.type === 'services' && Array.isArray(currentSection.content.items)">
                                    <div class="space-y-2">
                                        <p class="text-xs font-bold text-fm-text">Service cards</p>
                                        <template x-for="(item, idx) in currentSection.content.items" :key="idx">
                                            <div class="space-y-1.5 rounded-xl border border-fm-text/10 bg-fm-bg/50 p-2.5">
                                                <input type="text" x-model="item.name" placeholder="Service name" class="w-full rounded-lg border border-fm-text/15 bg-white px-2.5 py-1 text-xs font-semibold">
                                                <input type="text" x-model="item.description" placeholder="Short description" class="w-full rounded-lg border border-fm-text/15 bg-white px-2.5 py-1 text-xs">
                                            </div>
                                        </template>
                                    </div>
                                </template>

                                {{-- Sentences with Trust Receipts re-check --}}
                                <template x-if="Array.isArray(currentSection.content.sentences) && currentSection.content.sentences.length > 0">
                                    <div class="space-y-2.5 border-t border-fm-text/10 pt-3">
                                        <div class="flex items-center justify-between">
                                            <p class="text-xs font-bold text-fm-text">Section copy (checked by Trust Receipts)</p>
                                        </div>

                                        <template x-for="(sentence, sIdx) in currentSection.content.sentences" :key="sIdx">
                                            <div
                                                :class="sentence.status === 'unsupported' ? 'border-fm-danger/50 bg-rose-50/60' : 'border-fm-text/10 bg-fm-bg/40'"
                                                class="space-y-2 rounded-xl border p-2.5"
                                            >
                                                <div class="flex items-center justify-between gap-2">
                                                    <span :class="sentenceBadgeClass(sentence.status)" class="rounded-full px-2 py-0.5 text-[10px] font-bold uppercase" x-text="sentence.status"></span>
                                                    <span x-show="sentence.unmatched_tokens && sentence.unmatched_tokens.length > 0" class="text-[10px] font-semibold text-fm-danger">
                                                        Unverified: <span x-text="(sentence.unmatched_tokens || []).join(', ')"></span>
                                                    </span>
                                                </div>

                                                <textarea
                                                    x-model="sentence.text"
                                                    rows="2"
                                                    class="w-full rounded-lg border border-fm-text/15 bg-white px-2.5 py-1.5 text-xs text-fm-text"
                                                ></textarea>

                                                <template x-if="sentence.status === 'unsupported'">
                                                    <div class="flex items-center justify-end gap-2">
                                                        <button
                                                            type="button"
                                                            @click="removeSentence(sIdx)"
                                                            class="rounded-lg border border-fm-danger/30 bg-white px-2.5 py-1 text-[11px] font-semibold text-fm-danger hover:bg-rose-50"
                                                        >
                                                            Remove
                                                        </button>
                                                        <button
                                                            type="button"
                                                            @click="confirmSentence(sIdx)"
                                                            class="rounded-lg bg-fm-primary px-2.5 py-1 text-[11px] font-bold text-white hover:bg-fm-primary/90"
                                                        >
                                                            I confirm this
                                                        </button>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>

                            <button
                                type="button"
                                @click="saveCurrentSection()"
                                :disabled="saveState === 'saving'"
                                class="min-h-[42px] w-full rounded-xl bg-fm-primary px-4 py-2 text-xs font-bold text-white shadow-sm hover:bg-fm-primary/90 disabled:opacity-60"
                            >
                                Save changes &amp; check facts
                            </button>

                            {{-- Regenerate Section --}}
                            <div class="space-y-2 border-t border-fm-text/10 pt-3">
                                <label for="regen-instruction" class="block text-xs font-bold text-fm-text">Regenerate this section with AI</label>
                                <input
                                    id="regen-instruction"
                                    type="text"
                                    x-model="instruction"
                                    placeholder="Optional instruction (e.g., make it warmer)…"
                                    class="min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-xs text-fm-text"
                                >
                                <button
                                    type="button"
                                    @click="regenerateCurrentSection()"
                                    :disabled="regenerating"
                                    class="min-h-[40px] w-full rounded-xl border border-fm-primary bg-fm-primary-soft/50 px-4 py-2 text-xs font-bold text-fm-primary hover:bg-fm-primary-soft disabled:opacity-60"
                                >
                                    <span x-show="!regenerating">Regenerate section</span>
                                    <span x-show="regenerating" x-cloak>Regenerating…</span>
                                </button>
                            </div>
                        </div>

                        {{-- Facts Used Panel (ProvenancePanel) --}}
                        <div class="rounded-xl border border-fm-primary/10 bg-fm-surface p-4 shadow-sm space-y-3">
                            <h3 class="text-xs font-bold uppercase tracking-wider text-fm-primary">Facts used in this section</h3>

                            <template x-if="currentSection.facts_used.length === 0 && currentSection.menu_used.length === 0">
                                <p class="text-xs text-fm-muted">
                                    This section uses structural/wording data or business identity facts.
                                </p>
                            </template>

                            <ul class="space-y-2">
                                <template x-for="fact in currentSection.facts_used" :key="fact.id">
                                    <li class="rounded-xl border border-fm-text/10 bg-fm-bg/60 p-2.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold uppercase text-[10px] text-fm-primary" x-text="fact.field"></span>
                                            <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-fm-muted" x-text="fact.source"></span>
                                        </div>
                                        <p class="mt-1 font-semibold text-fm-text" x-text="fact.value"></p>
                                        <p x-show="fact.evidence" class="mt-0.5 italic text-[11px] text-fm-muted" x-text="`“${fact.evidence}”`"></p>
                                    </li>
                                </template>
                                <template x-for="menu in currentSection.menu_used" :key="`m-${menu.id}`">
                                    <li class="rounded-xl border border-fm-text/10 bg-fm-bg/60 p-2.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold uppercase text-[10px] text-fm-primary">Confirmed menu</span>
                                            <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-semibold text-fm-muted" x-text="menu.source"></span>
                                        </div>
                                        <p class="mt-1 font-semibold text-fm-text" x-text="`${menu.name} — ${menu.price || ''}`"></p>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>
                </template>
            </aside>
        </div>
    </div>
</x-layout.page-shell>
