@props([
    'name',
    'label',
    'id' => null,
    'type' => 'text',
    'value' => '',
    'hint' => null,
    'required' => false,
    'autocomplete' => null,
    'placeholder' => null,
])

@php
    $inputId = $id ?? $name;
    $hintId = $hint ? "{$inputId}-hint" : null;
    $errorId = $errors->has($name) ? "{$inputId}-error" : null;
    $describedBy = collect([$hintId, $errorId])->filter()->implode(' ');
@endphp

<div class="flex flex-col gap-1.5">
    <label for="{{ $inputId }}" class="text-sm font-semibold text-fm-text">
        {{ $label }}
        @if ($required)
            <span class="text-fm-danger" aria-hidden="true">*</span>
            <span class="sr-only">(required)</span>
        @endif
    </label>

    @if ($hint)
        <p id="{{ $hintId }}" class="text-xs text-fm-muted">{{ $hint }}</p>
    @endif

    <input
        id="{{ $inputId }}"
        name="{{ $name }}"
        type="{{ $type }}"
        value="{{ old($name, $value) }}"
        @if ($required) required @endif
        @if ($autocomplete) autocomplete="{{ $autocomplete }}" @endif
        @if ($placeholder) placeholder="{{ $placeholder }}" @endif
        @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
        @if ($errors->has($name)) aria-invalid="true" @endif
        {{ $attributes->merge([
            'class' => 'fm-control min-h-[48px] w-full rounded-xl border bg-white px-3.5 py-2.5 text-base text-fm-text placeholder:text-fm-muted/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-fm-primary ' . ($errors->has($name) ? 'border-fm-danger bg-rose-50/40' : 'border-fm-text/20')
        ]) }}
    >

    @error($name)
        <p id="{{ $errorId }}" class="flex items-center gap-1.5 text-xs font-medium text-fm-danger">
            <span aria-hidden="true">!</span>
            <span>{{ $message }}</span>
        </p>
    @enderror
</div>
