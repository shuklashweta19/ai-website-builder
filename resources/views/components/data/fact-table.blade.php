@props(['facts', 'project'])

<div class="overflow-hidden rounded-xl border border-fm-text/10 bg-white shadow-sm">
    @if ($facts->isEmpty())
        <div class="p-6 text-center text-sm text-fm-muted">
            No facts extracted yet. Add missing information below or re-run extraction once a Gemini API key is configured.
        </div>
    @else
        <div class="divide-y divide-fm-text/10">
            @foreach ($facts as $fact)
                <div class="p-4 sm:px-5">
                    <div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
                        <div class="min-w-0 flex-1 space-y-1.5">
                            <div class="flex flex-wrap items-center gap-2">
                                <span class="rounded-md bg-fm-bg px-2 py-0.5 text-[11px] font-bold uppercase tracking-wide text-fm-text">
                                    {{ str_replace('_', ' ', $fact->field) }}
                                </span>
                                <x-feedback.source-badge :fact="$fact" />
                                @php
                                    $statusColors = [
                                        'confirmed' => 'bg-emerald-100 text-emerald-800',
                                        'user_provided' => 'bg-fm-primary-soft text-fm-primary',
                                        'unverified' => 'bg-slate-100 text-fm-muted',
                                    ];
                                @endphp
                                <span class="rounded-full px-2 py-0.5 text-[11px] font-semibold {{ $statusColors[$fact->status] ?? 'bg-slate-100 text-fm-muted' }}">
                                    {{ str_replace('_', ' ', ucfirst($fact->status)) }}
                                </span>
                                @if (!empty($fact->metadata_json['role']))
                                    <span class="rounded-full bg-fm-accent/30 px-2 py-0.5 text-[10px] font-bold uppercase text-fm-text">
                                        {{ $fact->metadata_json['role'] }}
                                    </span>
                                @endif
                                @if (($fact->metadata_json['flag'] ?? null) === 'evidence not found in source')
                                    <span class="rounded-full bg-amber-100 px-2 py-0.5 text-[10px] font-bold text-amber-900">
                                        evidence not found in source
                                    </span>
                                @endif
                            </div>

                            @if ($fact->evidence)
                                <p class="text-xs italic text-fm-muted">Evidence: “{{ $fact->evidence }}”</p>
                            @endif
                        </div>

                        <div class="flex flex-wrap items-center gap-2 lg:w-[460px] lg:justify-end">
                            <form action="{{ route('projects.review.facts.update', [$project->token, $fact->id]) }}" method="POST" class="flex flex-1 items-center gap-2">
                                @csrf
                                @method('PATCH')
                                <label for="fact-val-{{ $fact->id }}" class="sr-only">Value for {{ $fact->field }}</label>
                                <input
                                    id="fact-val-{{ $fact->id }}"
                                    name="value"
                                    type="text"
                                    required
                                    value="{{ $fact->value }}"
                                    class="min-h-[40px] w-full rounded-xl border border-fm-text/20 px-3 py-1.5 text-sm text-fm-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-fm-primary"
                                >
                                <button
                                    type="submit"
                                    class="min-h-[40px] shrink-0 rounded-xl border border-fm-primary/30 bg-fm-primary-soft/40 px-3 py-1.5 text-xs font-bold text-fm-primary hover:bg-fm-primary-soft"
                                >
                                    {{ $fact->status === 'unverified' ? 'Confirm' : 'Save' }}
                                </button>
                            </form>

                            <form action="{{ route('projects.review.facts.destroy', [$project->token, $fact->id]) }}" method="POST">
                                @csrf
                                @method('DELETE')
                                <button
                                    type="submit"
                                    title="Reject and remove from website facts (kept in audit log)"
                                    class="min-h-[40px] rounded-xl border border-fm-danger/25 px-3 py-1.5 text-xs font-semibold text-fm-danger hover:bg-rose-50"
                                >
                                    Reject
                                </button>
                            </form>
                        </div>
                    </div>
                </div>
            @endforeach
        </div>
    @endif
</div>
