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

<nav aria-label="Build progress" class="border-t border-fm-primary/10 bg-fm-bg/70">
    <ol class="mx-auto flex max-w-5xl items-center gap-2 overflow-x-auto px-4 py-3 text-xs sm:px-6">
        @foreach ($steps as $index => $step)
            @php
                $isActive = $index === $currentIndex;
                $isDone = $index < $currentIndex;
            @endphp
            <li class="flex shrink-0 items-center gap-2" @if($isActive) aria-current="step" @endif>
                @if ($step['url'] && !$isActive)
                    <a href="{{ $step['url'] }}" class="inline-flex items-center gap-2 rounded-full px-2.5 py-1 font-semibold transition {{ $isDone ? 'bg-fm-primary-soft/70 text-fm-primary hover:bg-fm-primary-soft' : 'text-fm-muted hover:text-fm-text' }}">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px] {{ $isDone ? 'bg-fm-primary text-white' : 'bg-fm-muted/15 text-fm-muted' }}">{{ $index + 1 }}</span>
                        <span>{{ $step['label'] }}</span>
                    </a>
                @else
                    <span class="inline-flex items-center gap-2 rounded-full px-2.5 py-1 font-semibold {{ $isActive ? 'bg-fm-primary text-white shadow-sm' : ($isDone ? 'bg-fm-primary-soft/70 text-fm-primary' : 'text-fm-muted') }}">
                        <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px] {{ $isActive ? 'bg-white/20 text-white' : ($isDone ? 'bg-fm-primary text-white' : 'bg-fm-muted/15 text-fm-muted') }}">{{ $index + 1 }}</span>
                        <span>{{ $step['label'] }}</span>
                    </span>
                @endif

                @if (!$loop->last)
                    <span class="text-fm-muted/40" aria-hidden="true">/</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
