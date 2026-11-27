@props(['candidate', 'project'])

<form action="{{ route('projects.review.candidates', $project->token) }}" method="POST" class="h-full">
    @csrf
    <input type="hidden" name="candidate_id" value="{{ $candidate->id }}">

    <button
        type="submit"
        class="flex h-full w-full flex-col justify-between rounded-xl border p-4 text-left transition focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-fm-primary {{ $candidate->selected ? 'border-fm-primary bg-fm-primary-soft/35 ring-2 ring-fm-primary/25' : 'border-fm-text/15 bg-white hover:border-fm-primary/50 hover:bg-fm-bg/50' }}"
    >
        <div class="space-y-1.5">
            <div class="flex items-start justify-between gap-2">
                <h3 class="text-sm font-bold text-fm-text">{{ $candidate->name }}</h3>
                @if ($candidate->selected)
                    <span class="shrink-0 rounded-full bg-fm-primary px-2 py-0.5 text-[11px] font-bold text-white">Selected</span>
                @else
                    <span class="shrink-0 rounded-full bg-fm-bg px-2 py-0.5 text-[11px] font-semibold text-fm-muted">Choose</span>
                @endif
            </div>

            @if ($candidate->address)
                <p class="text-xs text-fm-muted">{{ $candidate->address }}</p>
            @endif
            @if ($candidate->phone)
                <p class="text-xs font-semibold text-fm-text">{{ $candidate->phone }}</p>
            @endif
            @if ($candidate->url)
                <p class="truncate text-xs text-fm-primary underline">{{ $candidate->url }}</p>
            @endif
        </div>
    </button>
</form>
