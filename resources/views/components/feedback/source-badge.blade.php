@props(['fact' => null, 'label' => null, 'type' => null])

@php
    $sourceLabel = $label ?? $fact?->source?->label ?? ($fact?->status === 'user_provided' ? 'Added by you' : 'Source');
    $sourceType = $type ?? $fact?->source?->type ?? ($fact?->status === 'user_provided' ? 'owner' : 'source');
    $evidenceQuote = $fact?->evidence ? \Illuminate\Support\Str::limit($fact->evidence, 150) : null;
@endphp

<div
    x-data="{ open: false }"
    @mouseenter="open = true"
    @mouseleave="open = false"
    @focusin="open = true"
    @focusout="open = false"
    class="relative inline-block"
>
    <span
        tabindex="0"
        class="badge-info inline-flex cursor-help items-center gap-1 border border-[var(--border)] px-2.5 py-0.5 text-[13px] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[var(--primary)]"
    >
        <span class="text-[11px] font-bold uppercase tracking-wide text-[var(--muted)]">{{ $sourceType }}</span>
        <span aria-hidden="true">·</span>
        <span class="max-w-[160px] truncate">{{ $sourceLabel }}</span>
    </span>

    <div
        x-show="open"
        x-cloak
        role="tooltip"
        class="builder-popover pointer-events-none absolute bottom-full left-0 z-30 mb-2 w-64 rounded-2xl p-3 text-left"
    >
        <p class="text-[13px] font-bold text-[var(--text)]">{{ $sourceLabel }}</p>
        @if ($evidenceQuote)
            <p class="mt-1 text-[13px] font-semibold italic text-[var(--muted)]">“{{ $evidenceQuote }}”</p>
        @else
            <p class="mt-1 text-[13px] font-semibold text-[var(--muted)]">Confirmed from this source.</p>
        @endif
    </div>
</div>
