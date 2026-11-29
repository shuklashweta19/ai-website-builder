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
    <label for="{{ $inputId }}" class="text-[13px] font-semibold text-[#1E1B4B]">
        {{ $label }}
        @if ($required)
            <span class="text-[#E11D48]" aria-hidden="true">*</span>
            <span class="sr-only">(required)</span>
        @endif
    </label>

    @if ($hint)
        <p id="{{ $hintId }}" class="text-[13px] font-semibold text-[#6B6A8F]">{{ $hint }}</p>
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
            'class' => 'fm-control min-h-[48px] w-full rounded-2xl border bg-white px-4 py-2.5 text-base text-[#1E1B4B] placeholder:text-[#6B6A8F]/65 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#4338F0] ' . ($errors->has($name) ? 'border-[#E11D48] bg-rose-50/40' : 'border-[#9B5CF6]/35')
        ]) }}
    >

    @error($name)
        <p id="{{ $errorId }}" class="flex items-center gap-1.5 text-[13px] font-semibold text-[#E11D48]">
            <span aria-hidden="true">!</span>
            <span>{{ $message }}</span>
        </p>
    @enderror
</div>
