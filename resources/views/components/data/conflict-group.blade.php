@props(['conflict', 'project'])

<article
    x-data="{
        mode: 'choose',
        selectedNormalized: @js($conflict['candidates'][0]['normalized_value'] ?? ''),
        primaryNormalized: @js($conflict['candidates'][0]['normalized_value'] ?? ''),
        customValue: ''
    }"
    class="rounded-xl border border-fm-warning/50 bg-amber-50/35 p-5 shadow-sm sm:p-6"
>
    <div class="flex flex-wrap items-start justify-between gap-3 border-b border-fm-warning/25 pb-4">
        <div>
            <div class="flex items-center gap-2">
                <span class="inline-flex items-center rounded-full bg-amber-100 px-2.5 py-0.5 text-xs font-bold text-amber-900">
                    Conflict · {{ count($conflict['candidates']) }} values found
                </span>
                <span class="inline-flex items-center rounded-full bg-white px-2.5 py-0.5 text-xs font-semibold text-fm-primary border border-fm-primary/20">
                    Live Fact Debate
                </span>
            </div>
            <h3 class="mt-1.5 text-lg font-bold text-fm-text">{{ $conflict['field_label'] }}</h3>
            <p class="text-xs text-fm-muted">
                Compare sources, corroboration, freshness, and evidence below. The evidence score is advisory only — you decide what is true.
            </p>
        </div>
    </div>

    <div class="mt-4 grid gap-4 md:grid-cols-2">
        @foreach ($conflict['candidates'] as $idx => $candidate)
            <div
                @click="mode = 'choose'; selectedNormalized = @js($candidate['normalized_value'])"
                :class="(mode === 'choose' && selectedNormalized === @js($candidate['normalized_value'])) ? 'border-fm-primary ring-2 ring-fm-primary/20 bg-white' : 'border-fm-text/15 bg-white/90 hover:border-fm-primary/40'"
                class="cursor-pointer rounded-xl border p-4 transition"
            >
                <div class="flex items-start justify-between gap-2">
                    <div>
                        <p class="text-base font-bold text-fm-text break-words">{{ $candidate['display_value'] }}</p>
                        <p class="mt-0.5 text-[11px] text-fm-muted">Normalized: <code>{{ $candidate['normalized_value'] }}</code></p>
                    </div>
                    <div class="shrink-0 text-right">
                        <span class="inline-flex items-center rounded-full px-2.5 py-0.5 text-xs font-bold {{ $candidate['is_suggested'] ? 'bg-fm-primary-soft text-fm-primary' : 'bg-slate-100 text-fm-muted' }}">
                            Score {{ $candidate['evidence_score'] }}/100
                        </span>
                        @if ($candidate['is_suggested'])
                            <p class="mt-1 text-[10px] font-semibold text-fm-primary">Suggested (advisory)</p>
                        @endif
                    </div>
                </div>

                <div class="mt-3 flex flex-wrap items-center gap-1.5 text-[11px] text-fm-muted">
                    <span class="rounded bg-fm-bg px-2 py-0.5 font-semibold text-fm-text">
                        {{ $candidate['corroboration_count'] }} {{ $candidate['corroboration_count'] === 1 ? 'source' : 'sources' }}
                    </span>
                    <span class="rounded bg-fm-bg px-2 py-0.5">
                        {{ $candidate['freshest_human'] === 'Freshness: unknown' ? 'Freshness: unknown' : 'Freshest: ' . $candidate['freshest_human'] }}
                    </span>
                </div>

                <div class="mt-2.5 grid grid-cols-5 gap-1.5 rounded-lg bg-fm-bg/70 p-2 text-center text-[10px] text-fm-muted">
                    <div>
                        <p class="font-bold text-fm-text">{{ $candidate['score_breakdown']['corroboration'] }}</p>
                        <p>Corrob.</p>
                    </div>
                    <div>
                        <p class="font-bold text-fm-text">{{ $candidate['score_breakdown']['authority'] }}</p>
                        <p>Authority</p>
                    </div>
                    <div>
                        <p class="font-bold text-fm-text">{{ $candidate['score_breakdown']['freshness'] }}</p>
                        <p>Fresh</p>
                    </div>
                    <div>
                        <p class="font-bold text-fm-text">{{ $candidate['score_breakdown']['evidence'] }}</p>
                        <p>Evidence</p>
                    </div>
                    <div>
                        <p class="font-bold text-fm-text">{{ $candidate['score_breakdown']['specificity'] ?? 0 }}</p>
                        <p>Specific</p>
                    </div>
                </div>

                <div class="mt-3 space-y-2 border-t border-fm-text/10 pt-2.5">
                    @foreach ($candidate['sources'] as $src)
                        <div class="text-xs">
                            <div class="flex flex-wrap items-center justify-between gap-1">
                                <x-feedback.source-badge :label="$src['label']" :type="$src['type']" />
                                <span class="text-[11px] text-fm-muted">{{ $src['freshness_human'] }}</span>
                            </div>
                            @if (!empty($src['evidence']))
                                <blockquote class="mt-1 border-l-2 border-fm-primary/30 pl-2 text-[11px] italic text-fm-muted">
                                    “{{ $src['evidence'] }}”
                                </blockquote>
                            @endif
                        </div>
                    @endforeach
                </div>

                <form action="{{ route('projects.review.conflicts', $project->token) }}" method="POST" class="mt-3 pt-2 border-t border-fm-text/10">
                    @csrf
                    <input type="hidden" name="field" value="{{ $conflict['field'] }}">
                    <input type="hidden" name="resolution" value="choose">
                    <input type="hidden" name="normalized_value" value="{{ $candidate['normalized_value'] }}">
                    <button
                        type="submit"
                        class="min-h-[40px] w-full rounded-xl bg-fm-primary px-3.5 py-2 text-xs font-bold text-white transition hover:bg-fm-primary/90"
                    >
                        Use “{{ \Illuminate\Support\Str::limit($candidate['display_value'], 36) }}”
                    </button>
                </form>
            </div>
        @endforeach
    </div>

    <div class="mt-4 flex flex-col gap-3 rounded-xl border border-fm-text/10 bg-white p-4 sm:flex-row sm:items-end sm:justify-between">
        @if ($conflict['allow_both'])
            <form action="{{ route('projects.review.conflicts', $project->token) }}" method="POST" class="flex flex-wrap items-end gap-2">
                @csrf
                <input type="hidden" name="field" value="{{ $conflict['field'] }}">
                <input type="hidden" name="resolution" value="both">
                <div>
                    <label for="primary-{{ $conflict['field'] }}" class="block text-[11px] font-semibold text-fm-muted">Primary value if keeping both</label>
                    <select
                        id="primary-{{ $conflict['field'] }}"
                        name="primary_normalized"
                        class="mt-1 min-h-[40px] rounded-xl border border-fm-text/20 bg-white px-3 py-1.5 text-xs text-fm-text"
                    >
                        @foreach ($conflict['candidates'] as $candidate)
                            <option value="{{ $candidate['normalized_value'] }}">{{ \Illuminate\Support\Str::limit($candidate['display_value'], 40) }}</option>
                        @endforeach
                    </select>
                </div>
                <button
                    type="submit"
                    class="min-h-[40px] rounded-xl border border-fm-primary bg-fm-primary-soft/50 px-3.5 py-2 text-xs font-bold text-fm-primary hover:bg-fm-primary-soft"
                >
                    Keep both (Primary &amp; Secondary)
                </button>
            </form>
        @endif

        <form action="{{ route('projects.review.conflicts', $project->token) }}" method="POST" class="flex flex-1 flex-wrap items-end gap-2 sm:justify-end">
            @csrf
            <input type="hidden" name="field" value="{{ $conflict['field'] }}">
            <input type="hidden" name="resolution" value="custom">
            <div class="min-w-[200px] flex-1 sm:max-w-xs">
                <label for="custom-{{ $conflict['field'] }}" class="block text-[11px] font-semibold text-fm-muted">Or enter a custom value</label>
                <input
                    id="custom-{{ $conflict['field'] }}"
                    name="custom_value"
                    type="text"
                    required
                    placeholder="Type verified {{ strtolower($conflict['field_label']) }}…"
                    class="mt-1 min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-xs text-fm-text"
                >
            </div>
            <button
                type="submit"
                class="min-h-[40px] rounded-xl border border-fm-text/20 bg-fm-bg px-3.5 py-2 text-xs font-bold text-fm-text hover:bg-fm-text/10"
            >
                Use custom value
            </button>
        </form>
    </div>
</article>
