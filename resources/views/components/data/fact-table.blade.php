@props(['facts', 'project'])

<div class="builder-card overflow-hidden">
    @if ($facts->isEmpty())
        <div x-show="addedFacts.length === 0" class="flex flex-col items-center p-8 text-center">
            <svg class="animate-pulse-shape mb-3 h-14 w-14 text-[#4338F0]" viewBox="0 0 64 64" fill="none" aria-hidden="true">
                <circle cx="32" cy="32" r="24" fill="#D7F55C" fill-opacity="0.45" />
                <rect x="18" y="20" width="28" height="24" rx="6" stroke="#4338F0" stroke-width="2.5" fill="#FFFFFF" />
                <line x1="24" y1="29" x2="40" y2="29" stroke="#4338F0" stroke-width="2.5" stroke-linecap="round" />
                <line x1="24" y1="36" x2="34" y2="36" stroke="#9B5CF6" stroke-width="2.5" stroke-linecap="round" />
            </svg>
            <p class="text-sm font-semibold text-[#1E1B4B]">Nothing found yet.</p>
            <p class="mt-0.5 text-[13px] font-semibold text-[#6B6A8F]">Add any details below to include them on your site.</p>
        </div>
    @endif

    <div class="divide-y divide-[#9B5CF6]/15">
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
                        if (this.status === 'confirmed' || this.status === 'user_provided') return 'bg-[#D7F55C] text-[#1E1B4B]';
                        if (this.status === 'rejected') return 'bg-rose-100 text-[#E11D48]';
                        return 'bg-[#F5F5FF] text-[#6B6A8F] border border-[#9B5CF6]/25';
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
                :class="status === 'rejected' ? 'bg-rose-50/35 opacity-75' : ''"
                class="p-4 transition sm:px-5"
            >
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-[#F5F5FF] px-2.5 py-0.5 text-[13px] font-semibold uppercase tracking-wide text-[#1E1B4B]">
                                {{ str_replace('_', ' ', $fact->field) }}
                            </span>
                            <x-feedback.source-badge :fact="$fact" />
                            <span :class="badgeClass()" class="rounded-full px-2.5 py-0.5 text-[13px] font-semibold" x-text="badgeLabel()"></span>

                            <template x-if="role">
                                <span class="rounded-full bg-[#F9A8D4]/40 px-2.5 py-0.5 text-[12px] font-semibold uppercase text-[#1E1B4B]" x-text="role"></span>
                            </template>

                            <template x-if="flag === 'evidence not found in source'">
                                <span class="rounded-full bg-[#F59E0B]/20 px-2.5 py-0.5 text-[12px] font-semibold text-amber-900">
                                    evidence not found in source
                                </span>
                            </template>

                            <span x-show="savedTick" x-cloak class="inline-flex items-center gap-1 rounded-full bg-[#D7F55C] px-2.5 py-0.5 text-[12px] font-bold text-[#1E1B4B]">
                                ✓ Saved
                            </span>
                        </div>

                        @if ($fact->evidence)
                            <p class="break-words text-[13px] font-semibold italic text-[#6B6A8F]">Matched note: “{{ $fact->evidence }}”</p>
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
                                :class="status === 'rejected' ? 'line-through text-[#6B6A8F]' : 'text-[#1E1B4B]'"
                                class="min-h-[40px] w-full rounded-2xl border border-[#9B5CF6]/35 px-3 py-1.5 text-sm focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#4338F0]"
                            >
                            <button
                                type="submit"
                                :disabled="busyConfirm"
                                class="btn-secondary shrink-0 !min-h-[40px] !px-3.5 !py-1 !text-xs"
                            >
                                <span x-show="!busyConfirm" x-text="(status === 'unverified' || status === 'rejected' || draftValue.trim() !== savedValue) ? 'Confirm' : 'Confirm'"></span>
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
                                class="rounded-full px-3 py-1.5 text-[13px] font-semibold text-[#E11D48] hover:bg-rose-50 disabled:opacity-45"
                            >
                                <span x-show="!busyReject">Reject</span>
                                <span x-show="busyReject" x-cloak>…</span>
                            </button>
                        </form>
                    </div>
                </div>
                <p x-show="errorMsg" x-cloak role="alert" class="mt-2 text-[13px] font-semibold text-[#E11D48]" x-text="errorMsg"></p>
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
                        if (fact.status === 'rejected') return 'bg-rose-100 text-[#E11D48]';
                        if (fact.status === 'confirmed' || fact.status === 'user_provided') return 'bg-[#D7F55C] text-[#1E1B4B]';
                        return 'bg-[#F5F5FF] text-[#6B6A8F]';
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
                :class="fact.status === 'rejected' ? 'bg-rose-50/35 opacity-75' : ''"
                class="p-4 transition sm:px-5"
            >
                <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                    <div class="min-w-0 flex-1 space-y-1.5">
                        <div class="flex flex-wrap items-center gap-2">
                            <span class="rounded-full bg-[#F5F5FF] px-2.5 py-0.5 text-[13px] font-semibold uppercase tracking-wide text-[#1E1B4B]" x-text="fact.field_label"></span>
                            <span class="rounded-full border border-[#9B5CF6]/30 bg-[#F5F5FF] px-2.5 py-0.5 text-[13px] font-semibold text-[#4338F0]" x-text="fact.source_label"></span>
                            <span :class="badgeClass()" class="rounded-full px-2.5 py-0.5 text-[13px] font-semibold" x-text="badgeLabel()"></span>
                            <span x-show="savedTick" x-cloak class="inline-flex items-center gap-1 rounded-full bg-[#D7F55C] px-2.5 py-0.5 text-[12px] font-bold text-[#1E1B4B]">✓ Saved</span>
                        </div>
                    </div>

                    <div class="flex flex-wrap items-center gap-2 lg:w-[400px] lg:justify-end">
                        <div class="flex flex-1 items-center gap-2">
                            <input
                                type="text"
                                x-model="draftValue"
                                @blur="if (draftValue.trim() !== savedValue) confirmAdded()"
                                @keydown.enter.prevent="confirmAdded()"
                                class="min-h-[40px] w-full rounded-2xl border border-[#9B5CF6]/35 px-3 py-1.5 text-sm text-[#1E1B4B] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#4338F0]"
                            >
                            <button type="button" @click="confirmAdded()" :disabled="busyConfirm" class="btn-secondary shrink-0 !min-h-[40px] !px-3.5 !py-1 !text-xs">
                                <span x-show="!busyConfirm">Confirm</span>
                                <span x-show="busyConfirm" x-cloak>Saving…</span>
                            </button>
                        </div>
                        <button type="button" @click="rejectAdded()" :disabled="busyReject || fact.status === 'rejected'" class="rounded-full px-3 py-1.5 text-[13px] font-semibold text-[#E11D48] hover:bg-rose-50 disabled:opacity-45">
                            Reject
                        </button>
                    </div>
                </div>
                <p x-show="errorMsg" x-cloak role="alert" class="mt-2 text-[13px] font-semibold text-[#E11D48]" x-text="errorMsg"></p>
            </div>
        </template>
    </div>
</div>
