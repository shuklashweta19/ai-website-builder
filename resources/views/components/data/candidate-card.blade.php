@props(['candidate', 'project'])

<form
    action="{{ route('projects.review.candidates', $project->token) }}"
    method="POST"
    @submit.prevent="chooseCandidate({{ $candidate->id }}, @js($candidate->name))"
    class="h-full"
>
    @csrf
    <input type="hidden" name="candidate_id" value="{{ $candidate->id }}">

    <button
        type="submit"
        :disabled="candidateBusyId === {{ $candidate->id }}"
        :class="selectedCandidateId === {{ $candidate->id }}
            ? '!border-2 !border-[var(--primary)] !bg-[var(--surface-2)] ring-4 ring-[var(--highlight)]/45'
            : ''"
        class="builder-card builder-card-hover flex h-full w-full flex-col justify-between p-4 text-left focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)] disabled:opacity-75"
    >
        <div class="w-full space-y-2">
            <div class="flex items-start justify-between gap-2">
                <h3 class="text-base font-bold text-[var(--text)]">{{ $candidate->name }}</h3>

                <span x-show="candidateBusyId === {{ $candidate->id }}" x-cloak class="inline-flex shrink-0 items-center gap-1 rounded-full bg-[var(--primary-dark)] px-3 py-0.5 text-[12px] font-bold text-[var(--on-primary)]">
                    <svg class="h-3 w-3 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                    </svg>
                    Saving
                </span>
                <span x-show="candidateBusyId !== {{ $candidate->id }} && selectedCandidateId === {{ $candidate->id }}" class="badge-ready shrink-0">✓ Chosen</span>
                <span x-show="candidateBusyId !== {{ $candidate->id }} && selectedCandidateId !== {{ $candidate->id }}" class="builder-surface shrink-0 rounded-full border border-[var(--border-strong)] px-3 py-0.5 text-[13px] font-semibold text-[var(--primary-text)]">Choose</span>
            </div>

            @if ($candidate->address)
                <p class="text-[13px] font-semibold text-[var(--muted)]">{{ $candidate->address }}</p>
            @endif
            @if ($candidate->phone)
                <p class="text-sm font-bold text-[var(--text)]">{{ $candidate->phone }}</p>
            @endif
            @if ($candidate->url)
                <p class="truncate text-[13px] font-semibold text-[var(--primary-text)] underline">{{ $candidate->url }}</p>
            @endif
        </div>
    </button>
</form>
