@props(['status' => 'pending'])

@php
    $map = [
        'pending' => ['bg' => 'bg-slate-100 text-fm-muted', 'label' => 'Queued'],
        'processing' => ['bg' => 'bg-fm-primary-soft/70 text-fm-primary', 'label' => 'Reading…'],
        'ok' => ['bg' => 'bg-emerald-100 text-emerald-800', 'label' => 'Ready'],
        'blocked' => ['bg' => 'bg-amber-100 text-amber-800', 'label' => 'Blocked'],
        'failed' => ['bg' => 'bg-rose-100 text-fm-danger', 'label' => 'Needs attention'],
    ];
    $meta = $map[$status] ?? $map['pending'];
@endphp

<span class="inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold {{ $meta['bg'] }}">
    {{ $meta['label'] }}
</span>
