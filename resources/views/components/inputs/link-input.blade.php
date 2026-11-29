@props([
    'name',
    'label',
    'platform' => 'website',
    'id' => null,
    'hint' => null,
    'placeholder' => 'https://...',
])

@php
    $inputId = $id ?? $name;
    $hintId = $hint ? "{$inputId}-hint" : null;
    $errorId = $errors->has($name) ? "{$inputId}-error" : null;
    $describedBy = collect([$hintId, $errorId])->filter()->implode(' ');
@endphp

<div class="flex flex-col gap-1.5">
    <label for="{{ $inputId }}" class="text-[13px] font-semibold text-[#1E1B4B]">{{ $label }}</label>

    @if ($hint)
        <p id="{{ $hintId }}" class="text-[13px] font-semibold text-[#6B6A8F]">{{ $hint }}</p>
    @endif

    <div class="relative flex items-center">
        <span class="pointer-events-none absolute left-3.5 text-[#6B6A8F]" aria-hidden="true">
            @switch($platform)
                @case('instagram')
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <rect x="2" y="2" width="20" height="20" rx="5" ry="5" />
                        <path d="M16 11.37A4 4 0 1112.63 8 4 4 0 0116 11.37z" />
                        <line x1="17.5" y1="6.5" x2="17.51" y2="6.5" />
                    </svg>
                    @break
                @case('facebook')
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M18 2h-3a5 5 0 00-5 5v3H7v4h3v8h4v-8h3l1-4h-4V7a1 1 0 011-1h3z" />
                    </svg>
                    @break
                @case('google')
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <path d="M21 10c0 7-9 13-9 13s-9-6-9-13a9 9 0 0118 0z" />
                        <circle cx="12" cy="10" r="3" />
                    </svg>
                    @break
                @default
                    <svg class="h-4 w-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2">
                        <circle cx="12" cy="12" r="10" />
                        <line x1="2" y1="12" x2="22" y2="12" />
                        <path d="M12 2a15.3 15.3 0 014 10 15.3 15.3 0 01-4 10 15.3 15.3 0 01-4-10 15.3 15.3 0 014-10z" />
                    </svg>
            @endswitch
        </span>

        <input
            id="{{ $inputId }}"
            name="{{ $name }}"
            type="text"
            inputmode="url"
            autocorrect="off"
            autocapitalize="none"
            spellcheck="false"
            value="{{ old($name) }}"
            placeholder="{{ $placeholder }}"
            @if ($describedBy) aria-describedby="{{ $describedBy }}" @endif
            @if ($errors->has($name)) aria-invalid="true" @endif
            class="fm-control min-h-[48px] w-full rounded-2xl border bg-white py-2.5 pl-10 pr-3.5 text-base text-[#1E1B4B] placeholder:text-[#6B6A8F]/65 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#4338F0] {{ $errors->has($name) ? 'border-[#E11D48] bg-rose-50/40' : 'border-[#9B5CF6]/35' }}"
        >
    </div>

    @error($name)
        <p id="{{ $errorId }}" class="flex items-center gap-1.5 text-[13px] font-semibold text-[#E11D48]">
            <span aria-hidden="true">!</span>
            <span>{{ $message }}</span>
        </p>
    @enderror
</div>
