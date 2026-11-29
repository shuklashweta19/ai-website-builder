@props([
    'current' => 'start',
    'project' => null,
])

@php
    $steps = [
        ['key' => 'start', 'label' => 'Start', 'url' => route('projects.create')],
        ['key' => 'sources', 'label' => 'Sources', 'url' => $project ? route('projects.sources', $project->token) : null],
        ['key' => 'review', 'label' => 'Review facts', 'url' => $project ? route('projects.review', $project->token) : null],
        ['key' => 'generating', 'label' => 'Generating', 'url' => ($project && in_array($project->status, ['generating', 'generated', 'generation_failed', 'published'], true)) ? route('projects.generating', $project->token) : null],
        ['key' => 'editor', 'label' => 'Editor', 'url' => ($project && $project->site) ? route('projects.editor', $project->token) : null],
        ['key' => 'published', 'label' => 'Published', 'url' => ($project && $project->site && $project->site->published_at) ? route('projects.published', $project->token) : null],
    ];
    $currentIndex = collect($steps)->search(fn ($s) => $s['key'] === $current);
    if ($currentIndex === false) {
        $currentIndex = 0;
    }
@endphp

<nav aria-label="Build progress" class="builder-stepper-bar border-t">
    <ol class="mx-auto flex w-full max-w-[1200px] items-center gap-2 overflow-x-auto px-4 py-3 text-[13px] font-semibold lg:px-6">
        @foreach ($steps as $index => $step)
            @php
                $isActive = $index === $currentIndex;
                $isDone = $index < $currentIndex;
            @endphp
            <li class="flex shrink-0 items-center gap-2" @if($isActive) aria-current="step" @endif>
                @if ($step['url'] && !$isActive)
                    <a
                        href="{{ $step['url'] }}"
                        class="inline-flex items-center gap-2 rounded-full px-3 py-1 transition {{ $isDone ? 'bg-[var(--highlight)] text-[var(--highlight-text)] shadow-sm hover:brightness-95' : 'border border-[var(--border-strong)] bg-[var(--surface)] text-[var(--muted)] hover:border-[var(--primary)] hover:text-[var(--primary-text)]' }}"
                    >
                        <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold {{ $isDone ? 'bg-[var(--highlight-text)] text-[var(--highlight)]' : 'bg-[var(--surface-2)] text-[var(--muted)]' }}">{{ $index + 1 }}</span>
                        <span>{{ $step['label'] }}</span>
                    </a>
                @else
                    <span
                        class="inline-flex items-center gap-2 rounded-full px-3 py-1 {{ $isActive ? 'bg-[var(--primary-dark)] text-[var(--on-primary)] shadow-sm' : ($isDone ? 'bg-[var(--highlight)] text-[var(--highlight-text)]' : 'border border-[var(--border-strong)] bg-[var(--surface)] text-[var(--muted)]') }}"
                    >
                        <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold {{ $isActive ? 'bg-[var(--highlight)] text-[var(--highlight-text)]' : ($isDone ? 'bg-[var(--highlight-text)] text-[var(--highlight)]' : 'bg-[var(--surface-2)] text-[var(--muted)]') }}">{{ $index + 1 }}</span>
                        <span>{{ $step['label'] }}</span>
                    </span>
                @endif

                @if (!$loop->last)
                    <span class="text-[var(--muted)] opacity-55" aria-hidden="true">/</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
