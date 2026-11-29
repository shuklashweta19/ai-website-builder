@props([
    'backHref' => null,
    'backLabel' => null,
    'nextLabel' => 'Continue',
    'nextHref' => null,
    'nextForm' => null,
    'nextDisabled' => false,
    'nextDisabledExpr' => null,
    'nextTooltip' => null,
    'nextTooltipExpr' => null,
    'nextExternal' => false,
])

<div class="sticky bottom-3 z-20 mt-8">
    <div class="builder-card flex w-full flex-col items-stretch justify-between gap-3 px-4 py-3.5 sm:flex-row sm:items-center sm:px-6">
        <div class="flex items-center">
            @if ($backHref && $backLabel)
                <a href="{{ $backHref }}" class="btn-secondary">
                    <span aria-hidden="true">←</span>
                    <span>{{ $backLabel }}</span>
                </a>
            @else
                <span class="text-[13px] font-semibold text-[var(--muted)]">Step 1 of 6</span>
            @endif
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3">
            @if (isset($status))
                <div class="text-[13px] font-semibold text-[var(--muted)]">
                    {{ $status }}
                </div>
            @endif

            @if ($nextHref && !$nextForm)
                <div class="relative inline-block">
                    @if ($nextDisabledExpr)
                        <a
                            x-show="!({!! $nextDisabledExpr !!})"
                            href="{{ $nextHref }}"
                            @if($nextExternal) target="_blank" rel="noopener noreferrer" @endif
                            class="btn-primary"
                        >
                            <span>{{ $nextLabel }}</span>
                            <span class="btn-arrow" aria-hidden="true">→</span>
                        </a>
                        <button
                            x-show="{!! $nextDisabledExpr !!}"
                            type="button"
                            disabled
                            :title="{!! $nextTooltipExpr ?? json_encode((string) $nextTooltip) !!}"
                            class="btn-primary"
                        >
                            <span>{{ $nextLabel }}</span>
                            <span class="btn-arrow" aria-hidden="true">→</span>
                        </button>
                    @elseif ($nextDisabled)
                        <button
                            type="button"
                            disabled
                            title="{{ $nextTooltip }}"
                            class="btn-primary"
                        >
                            <span>{{ $nextLabel }}</span>
                            <span class="btn-arrow" aria-hidden="true">→</span>
                        </button>
                    @else
                        <a
                            href="{{ $nextHref }}"
                            @if($nextExternal) target="_blank" rel="noopener noreferrer" @endif
                            class="btn-primary"
                        >
                            <span>{{ $nextLabel }}</span>
                            <span class="btn-arrow" aria-hidden="true">→</span>
                        </a>
                    @endif
                </div>
            @else
                <button
                    type="submit"
                    @if($nextForm) form="{{ $nextForm }}" @endif
                    @if($nextDisabledExpr) :disabled="{!! $nextDisabledExpr !!}" :title="({!! $nextDisabledExpr !!}) ? ({!! $nextTooltipExpr ?? json_encode((string) $nextTooltip) !!}) : ''" @elseif($nextDisabled) disabled title="{{ $nextTooltip }}" @endif
                    class="btn-primary"
                >
                    <span>{{ $nextLabel }}</span>
                    <span class="btn-arrow" aria-hidden="true">→</span>
                </button>
            @endif
        </div>
    </div>
</div>
