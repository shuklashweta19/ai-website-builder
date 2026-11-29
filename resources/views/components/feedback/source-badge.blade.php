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
        class="inline-flex cursor-help items-center gap-1 rounded-full border border-[#9B5CF6]/30 bg-[#F5F5FF] px-2.5 py-0.5 text-[13px] font-semibold text-[#4338F0] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#4338F0]"
    >
        <span class="uppercase text-[11px] font-bold tracking-wide text-[#6B6A8F]">{{ $sourceType }}</span>
        <span aria-hidden="true">·</span>
        <span class="max-w-[160px] truncate">{{ $sourceLabel }}</span>
    </span>

    <div
        x-show="open"
        x-cloak
        role="tooltip"
        class="pointer-events-none absolute bottom-full left-0 z-30 mb-2 w-64 rounded-2xl border border-[#9B5CF6]/30 bg-white p-3 text-left shadow-xl"
    >
        <p class="text-[13px] font-bold text-[#1E1B4B]">{{ $sourceLabel }}</p>
        @if ($evidenceQuote)
            <p class="mt-1 text-[13px] font-semibold italic text-[#6B6A8F]">“{{ $evidenceQuote }}”</p>
        @else
            <p class="mt-1 text-[13px] font-semibold text-[#6B6A8F]">Confirmed from this source.</p>
        @endif
    </div>
</div>
