@props([
    'sentence',
    'usableFacts',
    'trustMode' => false,
])

@php
    $text = $sentence['text'] ?? '';
    $status = $sentence['status'] ?? 'wording';
    $factIds = $sentence['fact_ids'] ?? [];
    $sources = collect($factIds)
        ->map(fn ($id) => $usableFacts->get((int) $id))
        ->filter()
        ->map(fn ($f) => ($f->source?->label ?? ($f->status === 'user_provided' ? 'Owner input' : 'Source')) . ': ' . \Illuminate\Support\Str::limit($f->value, 45))
        ->unique()
        ->implode(' | ');

    $highlightClass = match ($status) {
        'verified' => 'bg-emerald-100/90 text-emerald-950 border-b-2 border-emerald-500 px-1 rounded',
        'unsupported' => 'bg-rose-100 text-rose-950 border-b-2 border-fm-danger px-1 rounded',
        default => 'bg-amber-100/80 text-amber-950 border-b-2 border-fm-warning px-1 rounded',
    };
    $tooltip = match ($status) {
        'verified' => $sources !== '' ? "Verified from: {$sources}" : 'Verified against confirmed facts',
        'unsupported' => 'Unsupported claim: not found in confirmed facts',
        default => 'Marketing wording (contains no factual claims)',
    };
@endphp

@if ($trustMode)
    <span class="{{ $highlightClass }} inline transition" title="{{ $tooltip }}">{{ $text }}</span>
@else
    <span>{{ $text }}</span>
@endif
