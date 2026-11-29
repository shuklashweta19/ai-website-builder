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

<nav aria-label="Build progress" class="border-t border-[#9B5CF6]/15 bg-[#F5F5FF]/75">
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
                        class="inline-flex items-center gap-2 rounded-full px-3 py-1 transition {{ $isDone ? 'bg-[#D7F55C] text-[#1E1B4B] shadow-sm hover:brightness-95' : 'border border-[#4338F0]/25 bg-white text-[#6B6A8F] hover:border-[#4338F0] hover:text-[#4338F0]' }}"
                    >
                        <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold {{ $isDone ? 'bg-[#1E1B4B] text-[#D7F55C]' : 'bg-[#F5F5FF] text-[#6B6A8F]' }}">{{ $index + 1 }}</span>
                        <span>{{ $step['label'] }}</span>
                    </a>
                @else
                    <span
                        class="inline-flex items-center gap-2 rounded-full px-3 py-1 {{ $isActive ? 'bg-[#4338F0] text-white shadow-sm' : ($isDone ? 'bg-[#D7F55C] text-[#1E1B4B]' : 'border border-[#4338F0]/25 bg-white text-[#6B6A8F]') }}"
                    >
                        <span class="flex h-5 w-5 items-center justify-center rounded-full text-[11px] font-bold {{ $isActive ? 'bg-[#D7F55C] text-[#1E1B4B]' : ($isDone ? 'bg-[#1E1B4B] text-[#D7F55C]' : 'bg-[#F5F5FF] text-[#6B6A8F]') }}">{{ $index + 1 }}</span>
                        <span>{{ $step['label'] }}</span>
                    </span>
                @endif

                @if (!$loop->last)
                    <span class="text-[#9B5CF6]/45" aria-hidden="true">/</span>
                @endif
            </li>
        @endforeach
    </ol>
</nav>
