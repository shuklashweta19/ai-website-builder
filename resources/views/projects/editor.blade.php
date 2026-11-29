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
            siteDarkMode: @js((bool) ($site->dark_mode ?? false)),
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
            get isPresetAlwaysDark() {
                return Boolean(this.presets[this.selectedTheme]?.dark_mode);
            },
            get effectiveSiteDark() {
                return this.isPresetAlwaysDark || this.siteDarkMode;
            },
            get previewUrl() {
                return `/p/${this.token}/preview?trust=${this.trustMode ? 1 : 0}&theme=${encodeURIComponent(this.selectedTheme)}&dark=${this.effectiveSiteDark ? 1 : 0}&v=${this.previewBust}`;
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
            async toggleSiteDarkMode() {
                if (this.isPresetAlwaysDark) return;
                const next = !this.siteDarkMode;
                this.siteDarkMode = next;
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
                        body: JSON.stringify({ dark_mode: next }),
                    });
                    const data = await res.json();
                    if (!res.ok) throw new Error(data.message || 'Could not update site appearance.');
                    this.saveState = 'saved';
                } catch (e) {
                    this.siteDarkMode = !next;
                    this.refreshPreview();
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
                    verified: 'badge-ready !py-0.5 !text-[11px]',
                    wording: 'badge-muted !py-0.5 !text-[11px]',
                    unsupported: 'badge-warn px-2 py-0.5 text-[11px]',
                }[status] || 'badge-muted !py-0.5 !text-[11px]';
            }
        }"
        class="space-y-4"
    >
        {{-- Top Editor Bar: Big Headline + Instruction + Controls --}}
        <div class="builder-card flex flex-col justify-between gap-4 p-5 lg:flex-row lg:items-center">
            <div>
                <h1 class="text-2xl font-extrabold text-[var(--text)]">Make it yours</h1>
                <p class="text-[13px] font-semibold text-[var(--muted)]">Pick a look, tweak any section, and publish when everything looks spot on.</p>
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
                        <div x-show="open" x-cloak role="tooltip" class="builder-popover pointer-events-none absolute left-0 top-full z-30 mt-2 w-72 rounded-2xl p-3.5">
                            <p class="text-[13px] font-bold text-[var(--text)]">What the counts mean</p>
                            <ul class="mt-1.5 space-y-1 text-[12px] font-semibold text-[var(--muted)]">
                                <li><strong class="text-[var(--text)]">Backed by facts:</strong> matches what you confirmed</li>
                                <li><strong class="text-[var(--text)]">Friendly wording:</strong> style phrasing with no claims</li>
                                <li><strong class="text-[var(--danger-text)]">Needs your check:</strong> unconfirmed numbers or claims</li>
                            </ul>
                        </div>
                    </div>

                    <span class="text-[var(--primary-text)]"><span x-text="summary.verified_count"></span> backed by your facts</span>
                    <span class="text-[var(--muted)]"><span x-text="summary.wording_count"></span> friendly wording</span>
                    <span x-show="summary.unsupported_count > 0" class="text-[var(--danger-text)]">
                        <span x-text="summary.unsupported_count"></span> needs your check
                    </span>
                </div>
            </div>

            <div class="flex flex-wrap items-center gap-2.5">
                <span role="status" aria-live="polite" class="text-[13px] font-semibold">
                    <span x-show="saveState === 'saving'" class="text-[var(--primary-text)]">Saving…</span>
                    <span x-show="saveState === 'saved'" class="text-[var(--muted)]">Saved</span>
                    <span x-show="saveState === 'error'" class="text-[var(--danger-text)]" x-text="saveError || 'Save failed'"></span>
                </span>

                <button
                    type="button"
                    @click="trustMode = !trustMode; refreshPreview()"
                    :aria-pressed="trustMode"
                    title="Highlight every claim and verify its source"
                    :class="trustMode ? '!bg-[var(--primary-dark)] !text-[var(--on-primary)] !border-[var(--primary-dark)]' : ''"
                    class="btn-secondary !min-h-[38px] !px-3.5 !text-xs"
                >
                    <span x-text="trustMode ? 'Trust view: ON' : 'Trust view: OFF'"></span>
                </button>

                <div class="builder-surface-2 inline-flex rounded-full border p-0.5 text-xs font-bold" role="group" aria-label="Preview viewport">
                    <button
                        type="button"
                        @click="previewMode = 'desktop'"
                        :class="previewMode === 'desktop' ? 'builder-surface text-[var(--primary-text)] shadow-sm' : 'text-[var(--muted)] hover:text-[var(--text)]'"
                        class="rounded-full px-3.5 py-1.5 transition"
                    >
                        Desktop
                    </button>
                    <button
                        type="button"
                        @click="previewMode = 'mobile'"
                        :class="previewMode === 'mobile' ? 'builder-surface text-[var(--primary-text)] shadow-sm' : 'text-[var(--muted)] hover:text-[var(--text)]'"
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
            <div class="flex flex-wrap items-center justify-between gap-3 border-b border-[var(--border)] pb-3">
                <div>
                    <h2 class="text-base font-extrabold text-[var(--text)]">Accuracy Check Report</h2>
                    <p class="text-[13px] font-semibold text-[var(--muted)]">
                        Score: <strong class="text-[var(--primary-text)]"><span x-text="summary.trust_score"></span>%</strong> across your verified claims.
                    </p>
                </div>
                <button type="button" @click="recheckAll()" class="btn-secondary !min-h-[36px] !text-xs">
                    Re-check all claims
                </button>
            </div>

            <div class="grid gap-4 lg:grid-cols-2">
                <div class="space-y-2">
                    <h3 class="text-[13px] font-bold uppercase tracking-wider text-[var(--muted)]">Lines across sections</h3>
                    <div class="max-h-60 space-y-2 overflow-y-auto pr-1">
                        <template x-for="sec in sections" :key="`tv-${sec.id}`">
                            <template x-for="(sent, sIdx) in (sec.content?.sentences || [])" :key="`tv-${sec.id}-${sIdx}`">
                                <div class="builder-surface-2 rounded-2xl border p-3 text-xs">
                                    <div class="flex items-center justify-between gap-2">
                                        <div class="flex items-center gap-1.5">
                                            <span :class="sentenceBadgeClass(sent.status)" x-text="sent.status"></span>
                                            <span class="font-bold text-[var(--text)]" x-text="sec.label"></span>
                                        </div>
                                        <template x-if="sent.status === 'unsupported'">
                                            <div class="flex items-center gap-2">
                                                <button type="button" @click="selectedId = sec.id; removeSentence(sIdx)" class="text-[12px] font-semibold text-[var(--danger-text)] hover:underline">Remove</button>
                                                <button type="button" @click="selectedId = sec.id; confirmSentence(sIdx)" class="rounded-full bg-[var(--primary-dark)] px-2.5 py-0.5 text-[11px] font-bold text-[var(--on-primary)]">I confirm this</button>
                                            </div>
                                        </template>
                                    </div>
                                    <p class="mt-1 text-[var(--text)]" x-text="sent.text"></p>
                                </div>
                            </template>
                        </template>
                    </div>
                </div>

                <div class="space-y-2">
                    <h3 class="text-[13px] font-bold uppercase tracking-wider text-[var(--muted)]">Change history</h3>
                    <div class="builder-surface-2 max-h-60 divide-y divide-[var(--border)] overflow-y-auto rounded-2xl border px-3">
                        <template x-for="audit in audits" :key="audit.id">
                            <div class="py-2 text-xs">
                                <span class="badge-info px-2 py-0.5 text-[10px] font-bold uppercase" x-text="audit.action"></span>
                                <span class="ml-1 font-semibold text-[var(--text)]" x-text="audit.new_value || audit.old_value || ''"></span>
                                <span class="ml-1 text-[var(--muted)]" x-text="audit.when"></span>
                            </div>
                        </template>
                    </div>
                </div>
            </div>
        </section>

        {{-- Mobile Editor Tabs --}}
        <div class="builder-surface grid grid-cols-3 gap-1 rounded-2xl border p-1 text-xs font-bold lg:hidden">
            <button type="button" @click="mobileTab = 'sections'" :class="mobileTab === 'sections' ? 'bg-[var(--primary-dark)] text-[var(--on-primary)]' : 'text-[var(--muted)]'" class="rounded-xl py-2">Sections</button>
            <button type="button" @click="mobileTab = 'preview'" :class="mobileTab === 'preview' ? 'bg-[var(--primary-dark)] text-[var(--on-primary)]' : 'text-[var(--muted)]'" class="rounded-xl py-2">Preview</button>
            <button type="button" @click="mobileTab = 'edit'" :class="mobileTab === 'edit' ? 'bg-[var(--primary-dark)] text-[var(--on-primary)]' : 'text-[var(--muted)]'" class="rounded-xl py-2">Edit</button>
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
                    <h2 class="text-[13px] font-bold uppercase tracking-wider text-[var(--muted)]">Sections</h2>
                    <span class="text-[12px] font-semibold text-[var(--muted)]" x-text="`${sections.filter(s => s.visible).length}/${sections.length}`"></span>
                </div>

                <ul class="space-y-1.5">
                    <template x-for="sec in sections" :key="sec.id">
                        <li
                            :class="selectedId === sec.id ? 'border-[var(--primary)] bg-[var(--surface-2)]' : 'border-transparent hover:bg-[var(--surface-2)]/60'"
                            class="flex items-center justify-between gap-2 rounded-2xl border px-2.5 py-2 transition"
                        >
                            <button
                                type="button"
                                @click="selectedId = sec.id; mobileTab = 'edit'"
                                class="flex min-w-0 flex-1 items-center gap-2 text-left"
                            >
                                <span
                                    :class="hasUnsupported(sec) ? 'bg-[var(--danger)]' : (sec.visible ? 'bg-[var(--primary)]' : 'bg-[var(--muted)]/45')"
                                    class="h-2 w-2 shrink-0 rounded-full"
                                ></span>
                                <span
                                    :class="sec.visible ? 'text-[var(--text)] font-semibold' : 'text-[var(--muted)] line-through'"
                                    class="truncate text-xs"
                                    x-text="sec.label"
                                ></span>
                            </button>

                            <button
                                type="button"
                                @click="toggleVisibility(sec)"
                                :aria-label="sec.visible ? `Hide ${sec.label}` : `Show ${sec.label}`"
                                :title="sec.visible ? 'Hide this section on site' : 'Show this section on site'"
                                :class="sec.visible ? 'badge-ready !px-2.5 !py-0.5 !text-[11px]' : 'badge-muted px-2.5 py-0.5 text-[11px]'"
                                class="shrink-0"
                                x-text="sec.visible ? 'Shown' : 'Hidden'"
                            ></button>
                        </li>
                    </template>
                </ul>
            </aside>

            {{-- Center Pane: Flexible Live Preview (generated site iframe never shifts with builder dark mode) --}}
            <section
                :class="mobileTab === 'preview' ? 'block' : 'hidden lg:block'"
                class="builder-card min-w-0 p-3"
                aria-label="Live website preview"
            >
                <div class="mb-2 flex items-center justify-between px-1 text-[13px] font-semibold text-[var(--muted)]">
                    <span>Live Preview (<span x-text="previewMode === 'desktop' ? 'Desktop 1280px' : 'Mobile 390px'"></span>)</span>
                    <a :href="previewUrl" target="_blank" rel="noopener noreferrer" class="font-bold text-[var(--primary-text)] hover:underline">Open preview tab ↗</a>
                </div>

                <div x-ref="previewViewport" class="builder-surface-2 flex h-[640px] justify-center overflow-hidden rounded-2xl border">
                    <div
                        class="relative overflow-hidden bg-[#FFFFFF] transition-all duration-200"
                        style="color-scheme: light;"
                        :class="previewMode === 'mobile' ? 'border-x border-[var(--border-strong)] shadow-md' : 'w-full'"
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
                            class="border-0"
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
                {{-- Theme Preset Switcher + Optional Site Dark Version Toggle --}}
                <div class="builder-card space-y-3 p-4">
                    <div class="flex items-center justify-between">
                        <h3 class="text-base font-bold text-[var(--text)]">Site look &amp; colors</h3>
                        <span class="text-[12px] font-semibold text-[var(--primary-text)]" x-text="presets[selectedTheme]?.label || selectedTheme"></span>
                    </div>

                    <div class="grid grid-cols-2 gap-2">
                        @foreach ($themePresets as $key => $preset)
                            <button
                                type="button"
                                @click="switchTheme(@js($key))"
                                :class="selectedTheme === @js($key) ? 'border-2 border-[var(--primary)] bg-[var(--surface-2)] ring-2 ring-[var(--highlight)]' : 'builder-surface border hover:border-[var(--primary)]/60'"
                                class="rounded-2xl p-2.5 text-left transition"
                            >
                                <div class="flex items-center gap-1.5">
                                    <span class="h-3.5 w-3.5 rounded-full border border-[var(--border)]" style="background-color: {{ $preset['colors']['bg'] }}"></span>
                                    <span class="h-3.5 w-3.5 rounded-full" style="background-color: {{ $preset['colors']['primary'] }}"></span>
                                    <span class="h-3.5 w-3.5 rounded-full" style="background-color: {{ $preset['colors']['accent'] }}"></span>
                                </div>
                                <p class="mt-1.5 text-xs font-bold text-[var(--text)]">{{ $preset['label'] }}</p>
                                <p class="truncate text-[11px] font-semibold text-[var(--muted)]">{{ $preset['fonts_label'] }}</p>
                            </button>
                        @endforeach
                    </div>

                    <div class="builder-surface-2 flex items-center justify-between gap-3 rounded-2xl border px-3 py-2.5">
                        <div class="min-w-0">
                            <p class="text-[13px] font-bold text-[var(--text)]">Dark version of this site</p>
                            <p class="text-[12px] font-semibold text-[var(--muted)]" x-text="isPresetAlwaysDark ? 'Bold Studio stays dark by default.' : 'Applies dark colors to your live site.'"></p>
                        </div>
                        <button
                            id="site-dark-mode-toggle"
                            type="button"
                            role="switch"
                            :aria-checked="effectiveSiteDark"
                            :disabled="isPresetAlwaysDark"
                            @click="toggleSiteDarkMode()"
                            :class="effectiveSiteDark ? 'bg-[var(--primary-dark)]' : 'bg-[var(--border)]'"
                            class="relative inline-flex h-6 w-11 shrink-0 cursor-pointer items-center rounded-full p-0.5 transition disabled:cursor-not-allowed disabled:opacity-70 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                        >
                            <span class="sr-only">Dark version of this site</span>
                            <span
                                :class="effectiveSiteDark ? 'translate-x-5 bg-[var(--highlight)]' : 'translate-x-0 bg-[var(--surface)]'"
                                class="inline-block h-5 w-5 rounded-full shadow transition"
                            ></span>
                        </button>
                    </div>
                </div>

                <template x-if="currentSection">
                    <div class="space-y-4">
                        <div class="builder-card space-y-4 p-4">
                            <div class="flex items-center justify-between border-b border-[var(--border)] pb-3">
                                <div>
                                    <p class="text-[12px] font-semibold uppercase tracking-wider text-[var(--primary-text)]">Editing</p>
                                    <h3 class="text-lg font-bold text-[var(--text)]" x-text="currentSection.label"></h3>
                                </div>
                                <span
                                    :class="currentSection.visible ? 'badge-ready' : 'badge-muted px-2.5 py-0.5 text-[12px]'"
                                    x-text="currentSection.visible ? 'Shown' : 'Hidden'"
                                ></span>
                            </div>

                            <div class="space-y-3">
                                <template x-if="currentSection.type === 'hero'">
                                    <div class="space-y-2.5">
                                        <div>
                                            <label class="mb-1 block text-[13px] font-semibold text-[var(--text)]">Headline</label>
                                            <input type="text" x-model="currentSection.content.headline" class="builder-input min-h-[40px] w-full rounded-2xl px-3 py-1.5 text-sm">
                                        </div>
                                        <div>
                                            <label class="mb-1 block text-[13px] font-semibold text-[var(--text)]">Tagline</label>
                                            <input type="text" x-model="currentSection.content.tagline" class="builder-input min-h-[40px] w-full rounded-2xl px-3 py-1.5 text-sm">
                                        </div>
                                    </div>
                                </template>

                                <template x-if="currentSection.content && currentSection.content.heading !== undefined">
                                    <div>
                                        <label class="mb-1 block text-[13px] font-semibold text-[var(--text)]">Section heading</label>
                                        <input type="text" x-model="currentSection.content.heading" class="builder-input min-h-[40px] w-full rounded-2xl px-3 py-1.5 text-sm">
                                    </div>
                                </template>

                                <template x-if="currentSection.content && Array.isArray(currentSection.content.sentences)">
                                    <div class="space-y-2.5">
                                        <p class="text-[13px] font-semibold text-[var(--text)]">Copy lines</p>
                                        <template x-for="(sentence, sIdx) in currentSection.content.sentences" :key="sIdx">
                                            <div class="builder-surface-2 space-y-1.5 rounded-2xl border p-2.5">
                                                <div class="flex items-center justify-between gap-2">
                                                    <span :class="sentenceBadgeClass(sentence.status)" x-text="sentence.status"></span>
                                                    <span x-show="sentence.unmatched_tokens && sentence.unmatched_tokens.length > 0" class="text-[11px] font-semibold text-[var(--danger-text)]" x-text="`Check: ${sentence.unmatched_tokens.join(', ')}`"></span>
                                                </div>
                                                <textarea x-model="sentence.text" rows="2" class="builder-input w-full rounded-xl px-2.5 py-1.5 text-xs"></textarea>

                                                <template x-if="sentence.status === 'unsupported'">
                                                    <div class="flex items-center justify-end gap-2">
                                                        <button type="button" @click="removeSentence(sIdx)" class="text-[12px] font-semibold text-[var(--danger-text)] hover:underline">Remove</button>
                                                        <button type="button" @click="confirmSentence(sIdx)" class="rounded-full bg-[var(--primary-dark)] px-2.5 py-1 text-[11px] font-bold text-[var(--on-primary)]">I confirm this</button>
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

                            <div class="space-y-2 border-t border-[var(--border)] pt-3">
                                <label for="regen-instruction" class="block text-[13px] font-semibold text-[var(--text)]">Rewrite this section</label>
                                <input id="regen-instruction" type="text" x-model="instruction" placeholder="Optional tip (e.g., make it warmer)…" class="builder-input min-h-[40px] w-full rounded-2xl px-3 py-1.5 text-xs">
                                <button type="button" @click="regenerateCurrentSection()" :disabled="regenerating" class="btn-secondary w-full !min-h-[40px] !text-xs">
                                    <span x-show="!regenerating">Rewrite section</span>
                                    <span x-show="regenerating" x-cloak>Rewriting…</span>
                                </button>
                            </div>
                        </div>

                        {{-- Facts Used Panel --}}
                        <div class="builder-card space-y-3 p-4">
                            <h3 class="text-[13px] font-bold uppercase tracking-wider text-[var(--primary-text)]">Facts used in this section</h3>

                            <template x-if="currentSection.facts_used.length === 0 && currentSection.menu_used.length === 0">
                                <p class="text-[13px] font-semibold text-[var(--muted)]">
                                    Uses general layout or business title details.
                                </p>
                            </template>

                            <ul class="space-y-2">
                                <template x-for="fact in currentSection.facts_used" :key="fact.id">
                                    <li class="builder-surface-2 rounded-2xl border p-2.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold uppercase text-[11px] text-[var(--primary-text)]" x-text="fact.field"></span>
                                            <span class="builder-surface rounded-full border border-[var(--border)] px-2 py-0.5 text-[11px] font-semibold text-[var(--muted)]" x-text="fact.source"></span>
                                        </div>
                                        <p class="mt-1 font-bold text-[var(--text)]" x-text="fact.value"></p>
                                        <p x-show="fact.evidence" class="mt-0.5 text-[12px] italic text-[var(--muted)]" x-text="`“${fact.evidence}”`"></p>
                                    </li>
                                </template>
                                <template x-for="menu in currentSection.menu_used" :key="`m-${menu.id}`">
                                    <li class="builder-surface-2 rounded-2xl border p-2.5 text-xs">
                                        <div class="flex items-center justify-between gap-2">
                                            <span class="font-bold uppercase text-[11px] text-[var(--primary-text)]">Menu item</span>
                                            <span class="builder-surface rounded-full border border-[var(--border)] px-2 py-0.5 text-[11px] font-semibold text-[var(--muted)]" x-text="menu.source"></span>
                                        </div>
                                        <p class="mt-1 font-bold text-[var(--text)]" x-text="`${menu.name} — ${menu.price || ''}`"></p>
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
                <span x-text="`Theme: ${presets[selectedTheme]?.label || selectedTheme}${effectiveSiteDark ? ' (Dark)' : ''}`"></span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
