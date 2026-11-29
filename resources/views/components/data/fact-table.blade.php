@props(['facts', 'project'])

<div class="builder-card overflow-hidden">
    @if ($facts->isEmpty())
        <div x-show="addedFacts.length === 0" class="flex flex-col items-center p-8 text-center">
            <svg class="animate-pulse-shape mb-3 h-14 w-14 text-[var(--primary)]" viewBox="0 0 64 64" fill="none" aria-hidden="true">
                <circle cx="32" cy="32" r="24" fill="var(--highlight)" fill-opacity="0.35" />
                <rect x="18" y="20" width="28" height="24" rx="6" stroke="var(--primary)" stroke-width="2.5" fill="var(--surface)" />
                <line x1="24" y1="29" x2="40" y2="29" stroke="var(--primary)" stroke-width="2.5" stroke-linecap="round" />
                <line x1="24" y1="36" x2="34" y2="36" stroke="var(--secondary)" stroke-width="2.5" stroke-linecap="round" />
            </svg>
            <p class="text-sm font-semibold text-[var(--text)]">Nothing found yet.</p>
            <p class="mt-0.5 text-[13px] font-semibold text-[var(--muted)]">Add any details below to include them on your site.</p>
        </div>
    @endif

    <div class="divide-y divide-[var(--border)]">
        @foreach ($facts as $fact)
            <div
                id="fact-row-{{ $fact->id }}"
                x-data="{
                    status: @js($fact->status),
                    savedValue: @js($fact->value),
                    draftValue: @js($fact->value),
                    role: @js($fact->metadata_json['role'] ?? null),
                    flag: @js($fact->metadata_json['flag'] ?? null),
                    busyConfirm: false,
                    busyReject: false,
                    savedTick: false,
                    errorMsg: '',
                    badgeLabel() {
                        if (this.status === 'confirmed' || this.status === 'user_provided') return 'Confirmed';
                        if (this.status === 'rejected') return 'Rejected';
                        return 'Unverified';
                    },
                    badgeClass() {
                        if (this.status === 'confirmed' || this.status === 'user_provided') return 'badge-ready !py-0.5';
                        if (this.status === 'rejected') return 'badge-danger px-2.5 py-0.5 text-[13px]';
                        return 'badge-muted px-2.5 py-0.5 text-[13px]';
                    },
                    async confirmOrSave() {
                        const trimmed = this.draftValue.trim();
                        if (!trimmed) {
                            this.errorMsg = 'Please enter a value before saving.';
                            return;
                        }
                        this.busyConfirm = true;
                        this.errorMsg = '';
                        try {
                            const res = await window.reviewPostJson(
                                @js(route('projects.review.facts.update', [$project->token, $fact->id])),
                                'PATCH',
                                { value: trimmed }
                            );
                            this.savedValue = res.fact.value;
                            this.draftValue = res.fact.value;
                            this.status = res.fact.status;
                            this.flag = res.fact.flag;
                            this.savedTick = true;
                            setTimeout(() => { this.savedTick = false; }, 2200);
                            window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                        } catch (e) {
                            this.errorMsg = 'That didn\'t save. Try again.';
                        } finally {
                            this.busyConfirm = false;
                        }
                    },
                    saveOnBlur() {
                        if (this.draftValue.trim() !== '' && this.draftValue.trim() !== this.savedValue) {
                            this.confirmOrSave();
                        }
                    },
                    async rejectRow() {
                        this.busyReject = true;
                        this.errorMsg = '';
                        try {
                            const res = await window.reviewPostJson(
                                @js(route('projects.review.facts.destroy', [$project->token, $fact->id])),
                                'DELETE',
                                {}
                            );
                            this.status = 'rejected';
                            this.savedTick = true;
                            setTimeout(() => { this.savedTick = false; }, 2200);
                            window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                        } catch (e) {
                            this.errorMsg = 'That didn\'t save. Try again.';
                        } finally {
                            this.busyReject = false;
                        }
                    }
                }"
                @review-field-facts-updated.window="
                    if ($event.detail.field === @js($fact->field)) {
                        const match = ($event.detail.facts || []).find(f => f.id === {{ $fact->id }});
                        if (match) { status = match.status; savedValue = match.value; draftValue = match.value; role = match.role; }
                    }
                "
                :class="status === 'rejected' ? 'bg-[var(--danger-soft)] opacity-80' : ''"
                class="p-4 transition sm:px-5"
            >
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="builder-surface-2 rounded-full px-2.5 py-0.5 text-[13px] font-semibold uppercase tracking-wide text-[var(--text)]">
                                {{ str_replace('_', ' ', $fact->field) }}
                            </span>
                            <x-feedback.source-badge :fact="$fact" />
                            <span :class="badgeClass()" x-text="badgeLabel()"></span>

                            <template x-if="role">
                                <span class="badge-pink px-2.5 py-0.5 text-[12px] uppercase" x-text="role"></span>
                            </template>

                            <template x-if="flag === 'evidence not found in source'">
                                <span class="badge-warn px-2.5 py-0.5 text-[12px]">
                                    evidence not found in source
                                </span>
                            </template>

                            <span x-show="savedTick" x-cloak class="badge-ready !py-0.5 !text-[12px]">
                                ✓ Saved
                            </span>
                        </div>

                        @if ($fact->evidence)
                            <p class="break-words text-[13px] font-semibold italic text-[var(--muted)]">Matched note: “{{ $fact->evidence }}”</p>
                        @endif
                    </div>

                    <div class="flex flex-wrap items-center gap-2 lg:w-[400px] lg:justify-end">
                        <form
                            action="{{ route('projects.review.facts.update', [$project->token, $fact->id]) }}"
                            method="POST"
                            @submit.prevent="confirmOrSave()"
                            class="flex flex-1 items-center gap-2"
                        >
                            @csrf
                            @method('PATCH')
                            <label for="fact-val-{{ $fact->id }}" class="sr-only">Value for {{ $fact->field }}</label>
                            <input
                                id="fact-val-{{ $fact->id }}"
                                name="value"
                                type="text"
                                required
                                x-model="draftValue"
                                @blur="saveOnBlur()"
                                @keydown.enter.prevent="confirmOrSave()"
                                :class="status === 'rejected' ? 'line-through text-[var(--muted)]' : 'text-[var(--text)]'"
                                class="builder-input min-h-[40px] w-full rounded-2xl px-3 py-1.5 text-sm"
                            >
                            <button
                                type="submit"
                                :disabled="busyConfirm"
                                class="btn-secondary shrink-0 !min-h-[40px] !px-3.5 !py-1 !text-xs"
                            >
                                <span x-show="!busyConfirm">Confirm</span>
                                <span x-show="busyConfirm" x-cloak class="inline-flex items-center gap-1">
                                    <svg class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                    </svg>
                                    Saving
                                </span>
                            </button>
                        </form>

                        <form
                            action="{{ route('projects.review.facts.destroy', [$project->token, $fact->id]) }}"
                            method="POST"
                            @submit.prevent="rejectRow()"
                        >
                            @csrf
                            @method('DELETE')
                            <button
                                type="submit"
                                :disabled="busyReject || status === 'rejected'"
                                title="Reject and keep out of website facts"
                                class="rounded-full px-3 py-1.5 text-[13px] font-semibold text-[var(--danger-text)] hover:bg-[var(--danger-soft)] disabled:opacity-45"
                            >
                                <span x-show="!busyReject">Reject</span>
                                <span x-show="busyReject" x-cloak>…</span>
                            </button>
                        </form>
                    </div>
                </div>
                <p x-show="errorMsg" x-cloak role="alert" class="mt-2 text-[13px] font-semibold text-[var(--danger-text)]" x-text="errorMsg"></p>
            </div>
        @endforeach

        {{-- Newly added facts via AJAX (Add another detail / Gap-fill) --}}
        <template x-for="fact in addedFacts" :key="`added-${fact.id}`">
            <div
                x-data="{
                    draftValue: fact.value,
                    savedValue: fact.value,
                    busyConfirm: false,
                    busyReject: false,
                    savedTick: true,
                    errorMsg: '',
                    init() {
                        setTimeout(() => { this.savedTick = false; }, 2200);
                    },
                    badgeLabel() {
                        if (fact.status === 'rejected') return 'Rejected';
                        if (fact.status === 'confirmed' || fact.status === 'user_provided') return 'Confirmed';
                        return 'Unverified';
                    },
                    badgeClass() {
                        if (fact.status === 'rejected') return 'badge-danger px-2.5 py-0.5 text-[13px]';
                        if (fact.status === 'confirmed' || fact.status === 'user_provided') return 'badge-ready !py-0.5';
                        return 'badge-muted px-2.5 py-0.5 text-[13px]';
                    },
                    async confirmAdded() {
                        const trimmed = this.draftValue.trim();
                        if (!trimmed) return;
                        this.busyConfirm = true;
                        this.errorMsg = '';
                        try {
                            const res = await window.reviewPostJson(
                                `${@js(url('/p/'.$project->token.'/review/facts'))}/${fact.id}`,
                                'PATCH',
                                { value: trimmed }
                            );
                            fact.value = res.fact.value;
                            fact.status = res.fact.status;
                            this.savedValue = res.fact.value;
                            this.draftValue = res.fact.value;
                            this.savedTick = true;
                            setTimeout(() => { this.savedTick = false; }, 2200);
                            window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                        } catch (e) {
                            this.errorMsg = 'That didn\'t save. Try again.';
                        } finally {
                            this.busyConfirm = false;
                        }
                    },
                    async rejectAdded() {
                        this.busyReject = true;
                        this.errorMsg = '';
                        try {
                            const res = await window.reviewPostJson(
                                `${@js(url('/p/'.$project->token.'/review/facts'))}/${fact.id}`,
                                'DELETE',
                                {}
                            );
                            fact.status = 'rejected';
                            this.savedTick = true;
                            setTimeout(() => { this.savedTick = false; }, 2200);
                            window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                        } catch (e) {
                            this.errorMsg = 'That didn\'t save. Try again.';
                        } finally {
                            this.busyReject = false;
                        }
                    }
                }"
                :class="fact.status === 'rejected' ? 'bg-[var(--danger-soft)] opacity-80' : ''"
                class="p-4 transition sm:px-5"
            >
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="builder-surface-2 rounded-full px-2.5 py-0.5 text-[13px] font-semibold uppercase tracking-wide text-[var(--text)]" x-text="fact.field_label"></span>
                            <span class="badge-info border border-[var(--border)] px-2.5 py-0.5 text-[13px]" x-text="fact.source_label"></span>
                            <span :class="badgeClass()" x-text="badgeLabel()"></span>
                            <span x-show="savedTick" x-cloak class="badge-ready !py-0.5 !text-[12px]">✓ Saved</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 lg:w-[400px] lg:justify-end">
                        <div class="flex flex-1 items-center gap-2">
                            <input
                                type="text"
                                x-model="draftValue"
                                @blur="if (draftValue.trim() !== savedValue) confirmAdded()"
                                @keydown.enter.prevent="confirmAdded()"
                                class="builder-input min-h-[40px] w-full rounded-2xl px-3 py-1.5 text-sm"
                            >
                            <button type="button" @click="confirmAdded()" :disabled="busyConfirm" class="btn-secondary shrink-0 !min-h-[40px] !px-3.5 !py-1 !text-xs">
                                <span x-show="!busyConfirm">Confirm</span>
                                <span x-show="busyConfirm" x-cloak>Saving…</span>
                            </button>
                        </div>
                        <button type="button" @click="rejectAdded()" :disabled="busyReject || fact.status === 'rejected'" class="rounded-full px-3 py-1.5 text-[13px] font-semibold text-[var(--danger-text)] hover:bg-[var(--danger-soft)] disabled:opacity-45">
                            Reject
                        </button>
                    </div>
                </div>
                <p x-show="errorMsg" x-cloak role="alert" class="mt-2 text-[13px] font-semibold text-[var(--danger-text)]" x-text="errorMsg"></p>
            </div>
        </template>
    </div>
</div>
