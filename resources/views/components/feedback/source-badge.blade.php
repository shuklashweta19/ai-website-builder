@props(['fact' => null, 'label' => null, 'type' => null])

@php
    $sourceLabel = $label ?? $fact?->source?->label ?? ($fact?->status === 'user_provided' ? 'Owner input' : 'Source');
    $sourceType = $type ?? $fact?->source?->type ?? ($fact?->status === 'user_provided' ? 'user_provided' : 'source');
@endphp

<span class="inline-flex items-center gap-1 rounded-full border border-fm-primary/20 bg-fm-primary-soft/45 px-2.5 py-0.5 text-[11px] font-semibold text-fm-primary">
    <span class="uppercase text-[10px] opacity-75">{{ $sourceType }}</span>
    <span>·</span>
    <span class="truncate max-w-[160px]">{{ $sourceLabel }}</span>
</span>
