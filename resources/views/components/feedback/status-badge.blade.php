@props(['status' => 'pending'])

@php
    $map = [
        'pending' => ['cls' => 'badge-muted', 'label' => 'Queued'],
        'processing' => ['cls' => 'badge-info', 'label' => 'Reading…'],
        'ok' => ['cls' => 'badge-ready', 'label' => 'Ready'],
        'blocked' => ['cls' => 'badge-warn', 'label' => 'Blocked'],
        'failed' => ['cls' => 'badge-danger', 'label' => 'Needs attention'],
    ];
    $meta = $map[$status] ?? $map['pending'];
@endphp

<span class="{{ $meta['cls'] }} inline-flex items-center gap-1.5 px-2.5 py-1 text-xs">
    {{ $meta['label'] }}
</span>
