<x-layout.page-shell title="Customize your website" step="editor" :project="$project" :fullWidth="true">
    @php
        $themePresets = config('themes.presets', []);
    @endphp

    <div
        x-data="{
            sections: @js($initialSections),
            summary: @js($summary),
            audits: @js($initialAudits),
            selectedId: @js($initialSections[0]['id'] ?? null),
            selectedTheme: @js($site->theme ?? config('themes.default', 'fresh-minimal')),
            presets: @js($themePresets),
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
                return `/p/${this.token}/preview?trust=${this.trustMode ? 1 : 0}&theme=${encodeURIComponent(this.selectedTheme)}&v=${this.previewBust}`;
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
            async switchTheme(themeKey) {
                this.selectedTheme = themeKey;
                this.saveState = 'saving';
                this.saveError = '';
                this.refreshPreview();
                try {
                    const res = await fetch(`/p/${this.token}/editor/theme`, {
                        method: 'PATCH',
                        headers: {
                            'Accept': 'application/json',
                            'Content-Type': 'application/json',
                            'X-CSRF-TOKEN': this.csrfToken,
                        },
                        body: JSON.stringify({ theme: themeKey }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not switch preset.');
                    this.saveState = 'saved';
                } catch (e) {
                    this.saveState = 'error';
                    this.saveError = e.message;
                }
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
                    if (!res.ok) throw new Error(data.message || 'Could not check claims.');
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
                if (!sec || this.regenerating) return;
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
                    if (!res.ok) throw new Error(data.message || 'Could not rewrite section.');
                    this.instruction = '';
                    this.applyResponse(data);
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
                    if (!res.ok) throw new Error(data.message || 'Could not confirm claim.');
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
                    verified: 'bg-[#D7F55C] text-[#1E1B4B]',
                    wording: 'bg-[#F5F5FF] text-[#6B6A8F]',
                    unsupported: 'bg-[#F59E0B]/20 text-amber-950',
                }[status] || 'bg-[#F5F5FF] text-[#6B6A8F]';
            }
        }"
        class="space-y-4"
    >
        {{-- Top Editor Bar: Big Headline + Instruction + Controls --}}
        <div class="builder-card flex flex-col justify-between gap-4 p-5 lg:flex-row lg:items-center">
            <div>
                <h1 class="text-2xl font-extrabold text-[#1E1B4B]">Make it yours</h1>
                <p class="text-[13px] font-semibold text-[#6B6A8F]">Pick a look, tweak any section, and publish when everything looks spot on.</p>
                <div class="mt-2 flex flex-wrap items-center gap-2 text-[13px] font-semibold">
                    {{-- Trust badge with hover popover --}}
                    <div
                        x-data="{ open: false }"
                        @mouseenter="open = true"
                        @mouseleave="open = false"
                        class="relative inline-block"
                    >
                        <span tabindex="0" class="badge-ready cursor-help shadow-sm">
                            Trust Score: <span x-text="summary.trust_score"></span>%
                        </span>
                        <div x-show="open" x-cloak role="tooltip" class="pointer-events-none absolute left-0 top-full z-30 mt-2 w-72 rounded-2xl border border-[#9B5CF6]/30 bg-white p-3.5 shadow-xl">
                            <p class="text-[13px] font-bold text-[#1E1B4B]">What the counts mean</p>
                            <ul class="mt-1.5 space-y-1 text-[12px] font-semibold text-[#6B6A8F]">
                                <li><strong class="text-[#1E1B4B]">Backed by facts:</strong> matches what you confirmed</li>
                                <li><strong class="text-[#1E1B4B]">Friendly wording:</strong> style phrasing with no claims</li>
                                <li><strong class="text-[#E11D48]">Needs your check:</strong> unconfirmed numbers or claims</li>
                            </ul>
                        </div>
                    </div>

                    <span class="text-[#4338F0]"><span x-text="summary.verified_count"></span> backed by your facts</span>
                    <span class="text-[#6B6A8F]"><span x-text="summary.wording_count"></span> friendly wording</span>
                    <span x-show="summary.unsupported_count > 0" class="text-[#E11D48]">
                        <span x-text="summary.unsupported_count"></span> needs your check
                    </span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <span role="status" aria-live="polite" class="text-[13px] font-semibold">
                    <span x-show="saveState === 'saving'" class="text-[#4338F0]">Saving…</span>
                    <span x-show="saveState === 'saved'" class="text-[#6B6A8F]">Saved</span>
                    <span x-show="saveState === 'error'" class="text-[#E11D48]" x-text="saveError || 'Save failed'"></span>
                </span>

                <button
                    type="button"
                    @click="trustMode = !trustMode; refreshPreview()"
                    :aria-pressed="trustMode"
                    title="Highlight every claim and verify its source"
                    :class="trustMode ? '!bg-[#4338F0] !text-white !border-[#4338F0]' : ''"
                    class="btn-secondary !min-h-[38px] !px-3.5 !text-xs"
                >
                    <span x-text="trustMode ? 'Trust view: ON' : 'Trust view: OFF'"></span>
                </button>

                <div class="inline-flex rounded-full border border-[#9B5CF6]/25 bg-[#F5F5FF] p-0.5 text-xs font-bold" role="group" aria-label="Preview viewport">
                    <button
                        type="button"
                        @click="previewMode = 'desktop'"
                        :class="previewMode === 'desktop' ? 'bg-white text-[#4338F0] shadow-sm' : 'text-[#6B6A8F] hover:text-[#1E1B4B]'"
                        class="rounded-full px-3.5 py-1.5 transition"
                    >
                        Desktop
                    </button>
                    <button
                        type="button"
                        @click="previewMode = 'mobile'"
                        :class="previewMode === 'mobile' ? 'bg-white text-[#4338F0] shadow-sm' : 'text-[#6B6A8F] hover:text-[#1E1B4B]'"
                        class="rounded-full px-3.5 py-1.5 transition"
                    >
                        Mobile
                    </button>
                </div>

                @if ($site->published_at)
                    <a
                        href="{{ route('projects.published', $project->token) }}"
                        class="badge-ready !py-2 hover:brightness-95"
                    >
                        Launch Kit ↗
                    </a>
                @endif

                <form id="editor-publish-form" action="{{ route('projects.publish', $project->token) }}" method="POST">
                    @csrf
                    <button type="submit" class="btn-primary !min-h-[40px] !py-1.5 !pl-4 !pr-2 text-xs">
                        <span>{{ $site->published_at ? 'Update live site' : 'Publish website' }}</span>
                        <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
                    </button>
                </form>
            </div>
        </div>

        {{-- Trust View Drawer --}}
        <section
            x-show="trustMode"
            x-cloak
            aria-label="Accuracy breakdown"
            class="builder-card space-y-4 p-5"
        >
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[#9B5CF6]/15 pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-[#1E1B4B]">Accuracy Check Report</h2>
                    <p class="text-[13px] font-semibold text-[#6B6A8F]">
                        Score: <strong class="text-[#4338F0]"><span x-text="summary.trust_score"></span>%</strong> across your verified claims.
                    </p>
                </div>
                <button type="button" @click="recheckAll()" class="btn-secondary !min-h-[36px] !text-xs">
                    Re-check all claims
                </button>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="space-y-2">
                    <h3 class="text-[13px] font-bold uppercase tracking-wider text-[#6B6A8F]">Lines across sections</h3>
                    <div class="max-h-60 space-y-2 overflow-y-auto pr-1">
                        <template x-for="sec in sections" :key="`tv-${sec.id}`">
                            <template x-for="(sent, sIdx) in (sec.content?.sentences || [])" :key="`tv-${sec.id}-${sIdx}`">
                                <div class="rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/50 p-3 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span :class="sentenceBadgeClass(sent.status)" class="rounded-full px-2.5 py-0.5 text-[11px] font-bold uppercase" x-text="sent.status"></span>
                                            <span class="font-bold text-[#1E1B4B]" x-text="sec.label"></span>
                                        </div>
                                        <template x-if="sent.status === 'unsupported'">
                                            <div class="flex items-center gap-2">
                                                <button type="button" @click="selectedId = sec.id; removeSentence(sIdx)" class="text-[12px] font-semibold text-[#E11D48] hover:underline">Remove</button>
                                                <button type="button" @click="selectedId = sec.id; confirmSentence(sIdx)" class="rounded-full bg-[#4338F0] px-2.5 py-0.5 text-[11px] font-bold text-white">I confirm this</button>
                                            </div>
                                        </template>
                                    </div>
                                    <p class="mt-1 text-[#1E1B4B]" x-text="sent.text"></p>
                                </div>
                            </template>
                        </template>
                    </div>
                </div>

                <div class="space-y-2">
                    <h3 class="text-[13px] font-bold uppercase tracking-wider text-[#6B6A8F]">Change history</h3>
                    <div class="max-h-60 divide-y divide-[#9B5CF6]/15 overflow-y-auto rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/40 px-3">
                        <template x-for="audit in audits" :key="audit.id">
                            <div class="py-2 text-xs">
                                <span class="rounded-full bg-white px-2 py-0.5 text-[10px] font-bold uppercase text-[#4338F0]" x-text="audit.action"></span>
                                <span class="ml-1 font-semibold text-[#1E1B4B]" x-text="audit.new_value || audit.old_value || ''"></span>
                                <span class="ml-1 text-[#6B6A8F]" x-text="audit.when"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>

        {{-- Mobile Editor Tabs --}}
        <div class="grid grid-cols-3 gap-1 rounded-2xl border border-[#9B5CF6]/20 bg-white p-1 text-xs font-bold lg:hidden">
            <button type="button" @click="mobileTab = 'sections'" :class="mobileTab === 'sections' ? 'bg-[#4338F0] text-white' : 'text-[#6B6A8F]'" class="rounded-xl py-2">Sections</button>
            <button type="button" @click="mobileTab = 'preview'" :class="mobileTab === 'preview' ? 'bg-[#4338F0] text-white' : 'text-[#6B6A8F]'" class="rounded-xl py-2">Preview</button>
            <button type="button" @click="mobileTab = 'edit'" :class="mobileTab === 'edit' ? 'bg-[#4338F0] text-white' : 'text-[#6B6A8F]'" class="rounded-xl py-2">Edit</button>
        </div>

        {{-- Three-Pane Editor Grid: 240px sections, flexible preview, 340px inspector --}}
        <div class="grid gap-4 lg:grid-cols-[240px_minmax(0,1fr)_340px]">
            {{-- Left Pane: Sections (240px) --}}
            <aside
                :class="mobileTab === 'sections' ? 'block' : 'hidden lg:block'"
                class="builder-card p-3"
                aria-label="Website sections"
            >
                <div class="mb-2 flex items-center justify-between px-1">
                    <h2 class="text-[13px] font-bold uppercase tracking-wider text-[#6B6A8F]">Sections</h2>
                    <span class="text-[12px] font-semibold text-[#6B6A8F]" x-text="`${sections.filter(s => s.visible).length}/${sections.length}`"></span>
                </div>

                <ul class="space-y-1.5">
                    <template x-for="sec in sections" :key="sec.id">
                        <li
                            :class="selectedId === sec.id ? 'border-[#4338F0] bg-[#F5F5FF]' : 'border-transparent hover:bg-[#F5F5FF]/50'"
                            class="flex items-center justify-between gap-2 rounded-2xl border px-2.5 py-2 transition"
                        >
                            <button
                                type="button"
                                @click="selectedId = sec.id; mobileTab = 'edit'"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left"
                            >
                                <span
                                    :class="hasUnsupported(sec) ? 'bg-[#E11D48]' : (sec.visible ? 'bg-[#4338F0]' : 'bg-[#6B6A8F]/35')"
                                    class="h-2 w-2 shrink-0 rounded-full"
                                ></span>
                                <span
                                    :class="sec.visible ? 'text-[#1E1B4B] font-semibold' : 'text-[#6B6A8F] line-through'"
                                    class="truncate text-xs"
                                    x-text="sec.label"
                                ></span>
                            </button>

                            <button
                                type="button"
                                @click="toggleVisibility(sec)"
                                :aria-label="sec.visible ? `Hide ${sec.label}` : `Show ${sec.label}`"
                                :title="sec.visible ? 'Hide this section on site' : 'Show this section on site'"
                                :class="sec.visible ? 'bg-[#D7F55C] text-[#1E1B4B]' : 'bg-[#F5F5FF] text-[#6B6A8F]'"
                                class="shrink-0 rounded-full px-2.5 py-0.5 text-[11px] font-semibold"
                                x-text="sec.visible ? 'Shown' : 'Hidden'"
                            ></button>
                        </li>
                    </template>
                </ul>
            </aside>

            {{-- Center Pane: Flexible Live Preview --}}
            <section
                :class="mobileTab === 'preview' ? 'block' : 'hidden lg:block'"
                class="builder-card min-w-0 p-3"
                aria-label="Live website preview"
            >
                <div class="mb-2 flex items-center justify-between px-1 text-[13px] font-semibold text-[#6B6A8F]">
                    <span>Live Preview (<span x-text="previewMode === 'desktop' ? 'Desktop 1280px' : 'Mobile 390px'"></span>)</span>
                    <a :href="previewUrl" target="_blank" rel="noopener noreferrer" class="font-bold text-[#4338F0] hover:underline">Open preview tab ↗</a>
                </div>

                <div x-ref="previewViewport" class="flex h-[640px] justify-center overflow-hidden rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]">
                    <div
                        class="relative overflow-hidden bg-white transition-all duration-200"
                        :class="previewMode === 'mobile' ? 'border-x border-[#9B5CF6]/30 shadow-md' : 'w-full'"
                        :style="previewMode === 'desktop'
                            ? `width: 100%; height: 640px;`
                            : `width: ${Math.round(390 * mobileScale)}px; height: 640px;`"
                    >
                        <iframe
                            :src="previewUrl"
                            title="Generated website live preview"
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

            {{-- Right Pane: Theme Preset Switcher + Inspector + Facts Used (340px) --}}
            <aside
                :class="mobileTab === 'edit' ? 'block' : 'hidden lg:block'"
                class="min-w-0 space-y-4"
                aria-label="Section inspector"
            >
                {{-- Theme Preset Switcher --}}
                <div class="builder-card p-4 space-y-3">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-[#1E1B4B]">Site look &amp; colors</h3>
                        <span class="text-[12px] font-semibold text-[#4338F0]" x-text="presets[selectedTheme]?.label || selectedTheme"></span>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($themePresets as $key => $preset)
                            <button
                                type="button"
                                @click="switchTheme(@js($key))"
                                :class="selectedTheme === @js($key) ? 'border-2 border-[#4338F0] bg-[#F5F5FF] ring-2 ring-[#D7F55C]' : 'border border-[#9B5CF6]/25 bg-white hover:border-[#4338F0]/50'"
                                class="rounded-2xl p-2.5 text-left transition"
                            >
                                <div class="flex items-center gap-1.5">
                                    <span class="h-3.5 w-3.5 rounded-full border border-black/10" style="background-color: {{ $preset['colors']['bg'] }}"></span>
                                    <span class="h-3.5 w-3.5 rounded-full" style="background-color: {{ $preset['colors']['primary'] }}"></span>
                                    <span class="h-3.5 w-3.5 rounded-full" style="background-color: {{ $preset['colors']['accent'] }}"></span>
                                </div>
                                <p class="mt-1.5 text-xs font-bold text-[#1E1B4B]">{{ $preset['label'] }}</p>
                                <p class="truncate text-[11px] font-semibold text-[#6B6A8F]">{{ $preset['fonts_label'] }}</p>
                            </button>
                        @endforeach
                    </div>
                </div>

                <template x-if="currentSection">
                    <div class="space-y-4">
                        <div class="builder-card p-4 space-y-4">
                            <div class="flex items-center justify-between border-b border-[#9B5CF6]/15 pb-3">
                                <div>
                                    <p class="text-[12px] font-semibold uppercase tracking-wider text-[#4338F0]">Editing</p>
                                    <h3 class="text-lg font-bold text-[#1E1B4B]" x-text="currentSection.label"></h3>
                                </div>
                                <span
                                    :class="currentSection.visible ? 'badge-ready' : 'rounded-full bg-[#F5F5FF] px-2.5 py-0.5 text-[12px] font-semibold text-[#6B6A8F]'"
                                    x-text="currentSection.visible ? 'Shown' : 'Hidden'"
                                ></span>
                            </div>

                            <div class="space-y-3">
                                <template x-if="currentSection.type === 'hero'">
                                    <div class="space-y-2.5">
                                        <div>
                                            <label class="mb-1 block text-[13px] font-semibold text-[#1E1B4B]">Headline</label>
                                            <input type="text" x-model="currentSection.content.headline" class="min-h-[40px] w-full rounded-2xl border border-[#9B5CF6]/35 px-3 py-1.5 text-sm text-[#1E1B4B]">
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-[13px] font-semibold text-[#1E1B4B]">Tagline</label>
                                            <input type="text" x-model="currentSection.content.tagline" class="min-h-[40px] w-full rounded-2xl border border-[#9B5CF6]/35 px-3 py-1.5 text-sm text-[#1E1B4B]">
                                        </div>
                                    </div>
                                </template>

                                <template x-if="currentSection.content && currentSection.content.heading !== undefined">
                                    <div>
                                        <label class="mb-1 block text-[13px] font-semibold text-[#1E1B4B]">Section heading</label>
                                        <input type="text" x-model="currentSection.content.heading" class="min-h-[40px] w-full rounded-2xl border border-[#9B5CF6]/35 px-3 py-1.5 text-sm text-[#1E1B4B]">
                                    </div>
                                </template>

                                <template x-if="currentSection.content && Array.isArray(currentSection.content.sentences)">
                                    <div class="space-y-2.5">
                                        <p class="text-[13px] font-semibold text-[#1E1B4B]">Copy lines</p>
                                        <template x-for="(sentence, sIdx) in currentSection.content.sentences" :key="sIdx">
                                            <div class="space-y-1.5 rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/55 p-2.5">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span :class="sentenceBadgeClass(sentence.status)" class="rounded-full px-2 py-0.5 text-[11px] font-semibold uppercase" x-text="sentence.status"></span>
                                                    <span x-show="sentence.unmatched_tokens && sentence.unmatched_tokens.length > 0" class="text-[11px] font-semibold text-[#E11D48]" x-text="`Check: ${sentence.unmatched_tokens.join(', ')}`"></span>
                                                </div>
                                                <textarea x-model="sentence.text" rows="2" class="w-full rounded-xl border border-[#9B5CF6]/30 bg-white px-2.5 py-1.5 text-xs text-[#1E1B4B]"></textarea>

                                                <template x-if="sentence.status === 'unsupported'">
                                                    <div class="flex items-center justify-end gap-2">
                                                        <button type="button" @click="removeSentence(sIdx)" class="text-[12px] font-semibold text-[#E11D48] hover:underline">Remove</button>
                                                        <button type="button" @click="confirmSentence(sIdx)" class="rounded-full bg-[#4338F0] px-2.5 py-1 text-[11px] font-bold text-white">I confirm this</button>
                                                    </div>
                                                </template>
                                            </div>
                                        </template>
                                    </div>
                                </template>
                            </div>

                            <button type="button" @click="saveCurrentSection()" :disabled="saveState === 'saving'" class="btn-primary w-full !min-h-[42px] text-xs">
                                <span>Save changes &amp; check facts</span>
                                <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
                            </button>

                            <div class="space-y-2 border-t border-[#9B5CF6]/15 pt-3">
                                <label for="regen-instruction" class="block text-[13px] font-semibold text-[#1E1B4B]">Rewrite this section</label>
                                <input id="regen-instruction" type="text" x-model="instruction" placeholder="Optional tip (e.g., make it warmer)…" class="min-h-[40px] w-full rounded-2xl border border-[#9B5CF6]/35 px-3 py-1.5 text-xs text-[#1E1B4B]">
                                <button type="button" @click="regenerateCurrentSection()" :disabled="regenerating" class="btn-secondary w-full !min-h-[40px] !text-xs">
                                    <span x-show="!regenerating">Rewrite section</span>
                                    <span x-show="regenerating" x-cloak>Rewriting…</span>
                                </button>
                            </div>
                        </div>

                        {{-- Facts Used Panel --}}
                        <div class="builder-card p-4 space-y-3">
                            <h3 class="text-[13px] font-bold uppercase tracking-wider text-[#4338F0]">Facts used in this section</h3>

                            <template x-if="currentSection.facts_used.length === 0 && currentSection.menu_used.length === 0">
                                <p class="text-[13px] font-semibold text-[#6B6A8F]">
                                    Uses general layout or business title details.
                                </p>
                            </template>

                            <ul class="space-y-2">
                                <template x-for="fact in currentSection.facts_used" :key="fact.id">
                                    <li class="rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/60 p-2.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold uppercase text-[11px] text-[#4338F0]" x-text="fact.field"></span>
                                            <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-[#6B6A8F]" x-text="fact.source"></span>
                                        </div>
                                        <p class="mt-1 font-bold text-[#1E1B4B]" x-text="fact.value"></p>
                                        <p x-show="fact.evidence" class="mt-0.5 italic text-[12px] text-[#6B6A8F]" x-text="`“${fact.evidence}”`"></p>
                                    </li>
                                </template>
                                <template x-for="menu in currentSection.menu_used" :key="`m-${menu.id}`">
                                    <li class="rounded-2xl border border-[#9B5CF6]/20 bg-[#F5F5FF]/60 p-2.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold uppercase text-[11px] text-[#4338F0]">Menu item</span>
                                            <span class="rounded-full bg-white px-2 py-0.5 text-[11px] font-semibold text-[#6B6A8F]" x-text="menu.source"></span>
                                        </div>
                                        <p class="mt-1 font-bold text-[#1E1B4B]" x-text="`${menu.name} — ${menu.price || ''}`"></p>
                                    </li>
                                </template>
                            </ul>
                        </div>
                    </div>
                </template>
            </aside>
        </div>

        <x-layout.step-footer
            :backHref="route('projects.generating', $project->token)"
            backLabel="Back to Generating"
            :nextLabel="$site->published_at ? 'Next: Published' : 'Publish website'"
            nextForm="editor-publish-form"
        >
            <x-slot:status>
                <span x-text="`Theme: ${presets[selectedTheme]?.label || selectedTheme}`"></span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
