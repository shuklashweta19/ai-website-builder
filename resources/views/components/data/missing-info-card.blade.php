@props(['field', 'meta', 'project'])

<div class="rounded-xl border border-fm-text/15 bg-white p-4 shadow-sm">
    <div class="flex items-start justify-between gap-2">
        <div>
            <h3 class="text-sm font-bold text-fm-text">{{ $meta['label'] }}</h3>
            <p class="mt-0.5 text-xs text-fm-muted">{{ $meta['hint'] }}</p>
        </div>
        <form action="{{ route('projects.review.missing.skip', $project->token) }}" method="POST">
            @csrf
            <input type="hidden" name="field" value="{{ $field }}">
            <button type="submit" class="rounded-lg px-2 py-1 text-xs font-semibold text-fm-muted hover:bg-fm-bg hover:text-fm-text">
                Skip
            </button>
        </form>
    </div>

    <form action="{{ route('projects.review.facts.store', $project->token) }}" method="POST" class="mt-3 flex flex-col gap-2 sm:flex-row">
        @csrf
        <input type="hidden" name="field" value="{{ $field }}">
        <label for="missing-{{ $field }}" class="sr-only">{{ $meta['label'] }}</label>
        <input
            id="missing-{{ $field }}"
            name="value"
            type="text"
            required
            placeholder="{{ $meta['placeholder'] }}"
            class="min-h-[42px] flex-1 rounded-xl border border-fm-text/20 px-3 py-2 text-sm text-fm-text placeholder:text-fm-muted/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-fm-primary"
        >
        <button
            type="submit"
            class="min-h-[42px] shrink-0 rounded-xl bg-fm-primary px-4 py-2 text-xs font-bold text-white hover:bg-fm-primary/90"
        >
            Save fact
        </button>
    </form>
</div>
