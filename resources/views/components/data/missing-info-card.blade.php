@props(['field', 'meta', 'project'])

<div
    x-data="{
        val: '',
        busySave: false,
        busySkip: false,
        done: false,
        doneLabel: '',
        errorMsg: '',
        async saveGap() {
            const trimmed = this.val.trim();
            if (!trimmed) return;
            this.busySave = true;
            this.errorMsg = '';
            try {
                const res = await window.reviewPostJson(
                    @js(route('projects.review.facts.store', $project->token)),
                    'POST',
                    { field: @js($field), value: trimmed }
                );
                this.done = true;
                this.doneLabel = '✓ Saved';
                this.val = '';
                window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                if (res.fact) {
                    window.dispatchEvent(new CustomEvent('review-fact-added', { detail: res.fact }));
                }
            } catch (e) {
                this.errorMsg = 'That didn\'t save. Try again.';
            } finally {
                this.busySave = false;
            }
        },
        async skipGap() {
            this.busySkip = true;
            this.errorMsg = '';
            try {
                const res = await window.reviewPostJson(
                    @js(route('projects.review.missing.skip', $project->token)),
                    'POST',
                    { field: @js($field) }
                );
                this.done = true;
                this.doneLabel = 'Skipped';
                window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
            } catch (e) {
                this.errorMsg = 'That didn\'t save. Try again.';
            } finally {
                this.busySkip = false;
            }
        }
    }"
    class="builder-card builder-card-hover p-5"
>
    <div x-show="done" x-cloak class="flex items-center justify-between gap-2 text-sm">
        <div>
            <span class="font-bold text-[#1E1B4B]">{{ $meta['label'] }}</span>
            <span class="badge-ready ml-2" x-text="doneLabel"></span>
        </div>
        <button type="button" @click="done = false" class="text-[13px] font-semibold text-[#4338F0] hover:underline">Edit</button>
    </div>

    <div x-show="!done">
        <div class="flex items-start justify-between gap-2">
            <div>
                <h3 class="text-base font-bold text-[#1E1B4B]">{{ $meta['label'] }}</h3>
                <p class="mt-0.5 text-[13px] font-semibold text-[#6B6A8F]">{{ $meta['hint'] }}</p>
            </div>
            <form action="{{ route('projects.review.missing.skip', $project->token) }}" method="POST" @submit.prevent="skipGap()">
                @csrf
                <input type="hidden" name="field" value="{{ $field }}">
                <button
                    type="submit"
                    :disabled="busySkip"
                    class="rounded-full px-2.5 py-1 text-[13px] font-semibold text-[#6B6A8F] hover:bg-[#F5F5FF] hover:text-[#4338F0] disabled:opacity-60"
                >
                    <span x-show="!busySkip">Skip</span>
                    <span x-show="busySkip" x-cloak>…</span>
                </button>
            </form>
        </div>

        <form action="{{ route('projects.review.facts.store', $project->token) }}" method="POST" @submit.prevent="saveGap()" class="mt-3 flex flex-col gap-2 sm:flex-row">
            @csrf
            <input type="hidden" name="field" value="{{ $field }}">
            <label for="missing-{{ $field }}" class="sr-only">{{ $meta['label'] }}</label>
            <input
                id="missing-{{ $field }}"
                name="value"
                type="text"
                required
                x-model="val"
                placeholder="{{ $meta['placeholder'] }}"
                class="min-h-[44px] flex-1 rounded-2xl border border-[#9B5CF6]/35 bg-white px-3.5 py-2 text-sm text-[#1E1B4B] placeholder:text-[#6B6A8F]/65 focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#4338F0]"
            >
            <button
                type="submit"
                :disabled="busySave"
                class="btn-primary shrink-0 !min-h-[44px] !py-1.5 !pl-4 !pr-2 text-xs"
            >
                <span x-show="!busySave">Save</span>
                <span x-show="busySave" x-cloak class="inline-flex items-center gap-1">
                    <svg class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                    </svg>
                    Saving
                </span>
                <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
            </button>
        </form>

        <p x-show="errorMsg" x-cloak role="alert" class="mt-2 text-[13px] font-semibold text-[#E11D48]" x-text="errorMsg"></p>
    </div>
</div>
