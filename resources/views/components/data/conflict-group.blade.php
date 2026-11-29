@props(['conflict', 'project'])

<article
    x-data="{
        mode: 'choose',
        selectedNormalized: @js($conflict['candidates'][0]['normalized_value'] ?? ''),
        primaryNormalized: @js($conflict['candidates'][0]['normalized_value'] ?? ''),
        customValue: '',
        resolved: false,
        resolvedSummary: '',
        busyKey: null,
        saved: false,
        errorMsg: '',
        async resolveWith(payload, key, summaryLabel) {
            this.busyKey = key;
            this.errorMsg = '';
            try {
                const res = await window.reviewPostJson(
                    @js(route('projects.review.conflicts', $project->token)),
                    'POST',
                    payload
                );
                this.resolved = true;
                this.resolvedSummary = summaryLabel || res.message || 'Resolved';
                this.saved = true;
                setTimeout(() => { this.saved = false; }, 2200);
                window.dispatchEvent(new CustomEvent('review-summary', { detail: res.summary }));
                if (res.field_facts) {
                    window.dispatchEvent(new CustomEvent('review-field-facts-updated', { detail: { field: @js($conflict['field']), facts: res.field_facts } }));
                }
            } catch (e) {
                this.errorMsg = 'That didn\'t save. Try again.';
            } finally {
                this.busyKey = null;
            }
        }
    }"
    class="rounded-[20px] border-2 bg-amber-50/45 p-5 shadow-[0_10px_28px_-10px_rgba(245,158,11,0.18)] transition sm:p-6"
    :class="resolved ? 'border-[#9B5CF6]/25 bg-white/95' : 'border-[#F59E0B]/60'"
>
    {{-- Collapsed 1-line summary after AJAX resolution --}}
    <div x-show="resolved" x-cloak class="flex flex-wrap items-center justify-between gap-3">
        <div class="flex flex-wrap items-center gap-2.5">
            <span class="badge-ready">✓ Saved</span>
            <h3 class="text-lg font-bold text-[#1E1B4B]">{{ $conflict['field_label'] }}</h3>
            <span class="text-sm font-semibold text-[#6B6A8F]" x-text="resolvedSummary"></span>
        </div>
        <button
            type="button"
            @click="resolved = false"
            class="rounded-full px-3 py-1 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF]"
        >
            Edit
        </button>
    </div>

    <div x-show="!resolved">
        <div class="flex flex-wrap items-start justify-between gap-3 border-b border-[#F59E0B]/30 pb-4">
            <div>
                <div class="flex flex-wrap items-center gap-2">
                    <span class="inline-flex items-center rounded-full bg-[#F59E0B]/20 px-3 py-0.5 text-[13px] font-semibold text-amber-950">
                        {{ count($conflict['candidates']) }} different answers found
                    </span>
                </div>
                <h3 class="mt-1.5 text-xl font-bold text-[#1E1B4B]">{{ $conflict['field_label'] }}</h3>
                <p class="text-[13px] font-semibold text-[#6B6A8F]">
                    Compare where each answer came from and choose the one you want on your site.
                </p>
            </div>
        </div>

        <p x-show="errorMsg" x-cloak role="alert" class="mt-3 rounded-xl border border-[#E11D48]/30 bg-rose-50 px-3 py-2 text-[13px] font-semibold text-[#E11D48]" x-text="errorMsg"></p>

        <div class="mt-4 grid gap-4 md:grid-cols-2">
            @foreach ($conflict['candidates'] as $idx => $candidate)
                @php
                    $breakdown = $candidate['score_breakdown'] ?? [];
                    $placeCount = (int) ($candidate['corroboration_count'] ?? 1);
                    $authorityPts = (int) ($breakdown['authority'] ?? 0);
                    $specificityPts = (int) ($breakdown['specificity'] ?? 0);
                    $evidenceLabels = [];
                    $evidenceLabels[] = 'Found in '.$placeCount.' '.($placeCount === 1 ? 'place' : 'places');
                    if ($authorityPts >= 20) {
                        $evidenceLabels[] = 'From your own file';
                    } else {
                        $evidenceLabels[] = 'From public listing';
                    }
                    if ($conflict['field'] === 'address' && $specificityPts >= 10) {
                        $evidenceLabels[] = 'Looks like a complete address';
                    } elseif ($specificityPts >= 12) {
                        $evidenceLabels[] = 'Detailed entry';
                    }
                    $btnKey = 'choose-'.$idx;
                @endphp
                <div
                    @click="mode = 'choose'; selectedNormalized = @js($candidate['normalized_value'])"
                    :class="(mode === 'choose' && selectedNormalized === @js($candidate['normalized_value'])) ? '!border-2 !border-[#4338F0] ring-4 ring-[#D7F55C]/55 bg-white' : 'bg-white/95'"
                    class="builder-card builder-card-hover flex cursor-pointer flex-col justify-between p-4"
                >
                    <div>
                        <div class="flex items-start justify-between gap-2">
                            <div class="min-w-0">
                                <p class="break-words text-base font-bold text-[#1E1B4B]">{{ $candidate['display_value'] }}</p>
                            </div>
                            @if ($candidate['is_suggested'])
                                <div
                                    x-data="{ why: false }"
                                    @mouseenter="why = true"
                                    @mouseleave="why = false"
                                    class="relative shrink-0 text-right"
                                >
                                    <span class="badge-ready cursor-help shadow-sm">
                                        Suggested
                                    </span>
                                    <p class="mt-1 text-[12px] font-semibold text-[#4338F0]">Our best guess, you decide</p>

                                    <div
                                        x-show="why"
                                        x-cloak
                                        role="tooltip"
                                        class="pointer-events-none absolute right-0 top-full z-20 mt-1.5 w-56 rounded-2xl border border-[#9B5CF6]/30 bg-white p-3 text-left shadow-xl"
                                    >
                                        <p class="text-[12px] font-bold text-[#1E1B4B]">Why suggested?</p>
                                        <ul class="mt-1 space-y-0.5 text-[12px] font-semibold text-[#6B6A8F]">
                                            @foreach ($evidenceLabels as $chip)
                                                <li>• {{ $chip }}</li>
                                            @endforeach
                                        </ul>
                                    </div>
                                </div>
                            @endif
                        </div>

                        <div class="mt-3 flex flex-wrap items-center gap-1.5 text-[13px] font-semibold">
                            @foreach ($evidenceLabels as $chip)
                                <span class="rounded-full border border-[#9B5CF6]/25 bg-[#F5F5FF] px-2.5 py-0.5 text-[#1E1B4B]">
                                    {{ $chip }}
                                </span>
                            @endforeach
                            <span class="rounded-full bg-[#F5F5FF] px-2.5 py-0.5 text-[#6B6A8F]">
                                {{ $candidate['freshest_human'] === 'Freshness: unknown' ? 'Freshness: unknown' : 'Updated ' . $candidate['freshest_human'] }}
                            </span>
                        </div>

                        <div class="mt-3 space-y-2 border-t border-[#9B5CF6]/15 pt-2.5">
                            @foreach ($candidate['sources'] as $src)
                                <div class="text-[13px]">
                                    <div class="flex flex-wrap items-center justify-between gap-1">
                                        <x-feedback.source-badge :label="$src['label']" :type="$src['type']" />
                                        <span class="text-[12px] font-semibold text-[#6B6A8F]">
                                            {{ $src['freshness_human'] }}
                                        </span>
                                    </div>
                                    @if (!empty($src['evidence']))
                                        <blockquote class="mt-1 border-l-2 border-[#4338F0]/40 pl-2 text-[13px] font-semibold italic text-[#6B6A8F]">
                                            “{{ $src['evidence'] }}”
                                        </blockquote>
                                    @endif
                                </div>
                            @endforeach
                        </div>
                    </div>

                    <form
                        action="{{ route('projects.review.conflicts', $project->token) }}"
                        method="POST"
                        @submit.prevent="resolveWith({ field: @js($conflict['field']), resolution: 'choose', normalized_value: @js($candidate['normalized_value']) }, @js($btnKey), @js($candidate['display_value']))"
                        class="mt-3 border-t border-[#9B5CF6]/15 pt-3"
                    >
                        @csrf
                        <input type="hidden" name="field" value="{{ $conflict['field'] }}">
                        <input type="hidden" name="resolution" value="choose">
                        <input type="hidden" name="normalized_value" value="{{ $candidate['normalized_value'] }}">
                        <button
                            type="submit"
                            :disabled="busyKey === @js($btnKey)"
                            class="btn-primary w-full !min-h-[42px] text-xs"
                        >
                            <span x-show="busyKey !== @js($btnKey)">Use “{{ \Illuminate\Support\Str::limit($candidate['display_value'], 34) }}”</span>
                            <span x-show="busyKey === @js($btnKey)" x-cloak class="inline-flex items-center gap-1.5">
                                <svg class="h-3.5 w-3.5 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                </svg>
                                Saving…
                            </span>
                            <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
                        </button>
                    </form>
                </div>
            @endforeach
        </div>

        <div class="mt-4 flex flex-col gap-3 rounded-2xl border border-[#9B5CF6]/20 bg-white p-4 sm:flex-row sm:items-end sm:justify-between">
            @if ($conflict['allow_both'])
                <form
                    action="{{ route('projects.review.conflicts', $project->token) }}"
                    method="POST"
                    @submit.prevent="resolveWith({ field: @js($conflict['field']), resolution: 'both', primary_normalized: primaryNormalized }, 'both', 'Kept both values')"
                    class="flex flex-wrap items-end gap-2"
                >
                    @csrf
                    <input type="hidden" name="field" value="{{ $conflict['field'] }}">
                    <input type="hidden" name="resolution" value="both">
                    <div>
                        <label for="primary-{{ $conflict['field'] }}" class="block text-[13px] font-semibold text-[#6B6A8F]">Main one to highlight if keeping both</label>
                        <select
                            id="primary-{{ $conflict['field'] }}"
                            name="primary_normalized"
                            x-model="primaryNormalized"
                            class="mt-1 min-h-[40px] rounded-full border border-[#9B5CF6]/35 bg-white px-3.5 py-1.5 text-xs font-semibold text-[#1E1B4B]"
                        >
                            @foreach ($conflict['candidates'] as $candidate)
                                <option value="{{ $candidate['normalized_value'] }}">{{ \Illuminate\Support\Str::limit($candidate['display_value'], 40) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <button
                        type="submit"
                        :disabled="busyKey === 'both'"
                        class="rounded-full px-3 py-2 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF] disabled:opacity-60"
                    >
                        <span x-show="busyKey !== 'both'">Keep both</span>
                        <span x-show="busyKey === 'both'" x-cloak>Saving…</span>
                    </button>
                </form>
            @endif

            <form
                action="{{ route('projects.review.conflicts', $project->token) }}"
                method="POST"
                @submit.prevent="resolveWith({ field: @js($conflict['field']), resolution: 'custom', custom_value: customValue }, 'custom', customValue)"
                class="flex flex-1 flex-wrap items-end gap-2 sm:justify-end"
            >
                @csrf
                <input type="hidden" name="field" value="{{ $conflict['field'] }}">
                <input type="hidden" name="resolution" value="custom">
                <div class="min-w-[180px] flex-1 sm:max-w-xs">
                    <label for="custom-{{ $conflict['field'] }}" class="block text-[13px] font-semibold text-[#6B6A8F]">Or type your own answer</label>
                    <input
                        id="custom-{{ $conflict['field'] }}"
                        name="custom_value"
                        type="text"
                        required
                        x-model="customValue"
                        placeholder="Type verified {{ strtolower($conflict['field_label']) }}…"
                        class="mt-1 min-h-[40px] w-full rounded-full border border-[#9B5CF6]/35 px-3.5 py-1.5 text-xs text-[#1E1B4B]"
                    >
                </div>
                <button
                    type="submit"
                    :disabled="busyKey === 'custom'"
                    class="rounded-full px-3 py-2 text-[13px] font-semibold text-[#4338F0] hover:bg-[#F5F5FF] disabled:opacity-60"
                >
                    <span x-show="busyKey !== 'custom'">Save my answer</span>
                    <span x-show="busyKey === 'custom'" x-cloak>Saving…</span>
                </button>
            </form>
        </div>
    </div>
</article>
