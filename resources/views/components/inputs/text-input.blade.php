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
    <label for="{{ $inputId }}" class="text-[13px] font-semibold text-[var(--text)]">
        {{ $label }}
        @if ($required)
            <span class="text-[var(--danger)]" aria-hidden="true">*</span>
            <span class="sr-only">(required)</span>
        @endif
    </label>

    @if ($hint)
        <p id="{{ $hintId }}" class="text-[13px] font-semibold text-[var(--muted)]">{{ $hint }}</p>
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
            'class' => 'fm-control builder-input min-h-[48px] w-full rounded-2xl px-4 py-2.5 text-base ' . ($errors->has($name) ? '!border-[var(--danger)] !bg-[var(--danger-soft)]' : '')
        ]) }}
    >

    @error($name)
        <p id="{{ $errorId }}" class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--danger-text)]">
            <span aria-hidden="true">!</span>
            <span>{{ $message }}</span>
        </p>
    @enderror
</div>
