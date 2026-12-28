<x-layout.page-shell title="Dashboard" :showStepper="false" :decor="true">
    @php
        $statusMap = [
            'draft' => ['label' => 'Draft', 'class' => 'badge-muted'],
            'reading' => ['label' => 'Reading sources', 'class' => 'badge-info'],
            'review' => ['label' => 'Review facts', 'class' => 'badge-warn'],
            'ready_to_generate' => ['label' => 'Ready to generate', 'class' => 'badge-info'],
            'generating' => ['label' => 'Generating', 'class' => 'badge-info'],
            'generated' => ['label' => 'Ready in editor', 'class' => 'badge-pink'],
            'generation_failed' => ['label' => 'Needs retry', 'class' => 'badge-danger'],
            'published' => ['label' => 'Published', 'class' => 'badge-ready'],
        ];
    @endphp

    <div class="space-y-6">
        {{-- Dashboard Header Card --}}
        <section class="builder-card flex flex-col gap-4 p-6 sm:flex-row sm:items-center sm:justify-between sm:p-8">
            <div class="space-y-1.5">
                <span class="badge-info px-3 py-1 text-xs">Your workspace</span>
                <h1 class="text-2xl font-extrabold text-[var(--text)] sm:text-3xl">
                    Hello, {{ $user->name }}
                </h1>
                <p class="text-sm font-semibold text-[var(--muted)]">
                    @if ($projects->isEmpty())
                        Start your first business website whenever you're ready.
                    @else
                        You have {{ $projects->count() }} {{ $projects->count() === 1 ? 'website' : 'websites' }} saved to your account.
                    @endif
                </p>
            </div>

            <a href="{{ route('projects.create') }}" class="btn-primary shrink-0">
                <span>New website</span>
                <span class="btn-arrow" aria-hidden="true">→</span>
            </a>
        </section>

        @if ($projects->isEmpty())
            {{-- Empty State --}}
            <section class="builder-card flex flex-col items-center justify-center gap-5 px-6 py-14 text-center sm:py-16">
                <div class="builder-surface-2 flex h-24 w-24 items-center justify-center rounded-full border shadow-inner" aria-hidden="true">
                    <svg class="h-12 w-12 text-[var(--primary-text)]" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.75" stroke-linecap="round" stroke-linejoin="round">
                        <rect x="3" y="4" width="18" height="16" rx="3" />
                        <path d="M3 9h18" />
                        <path d="M8 14h4" />
                        <path d="M8 17h8" />
                    </svg>
                </div>
                <div class="max-w-md space-y-2">
                    <h2 class="text-2xl font-extrabold text-[var(--text)]">No websites yet</h2>
                    <p class="text-sm font-semibold text-[var(--muted)]">
                        Share your business name, links, or a quick menu photo—we'll turn verified facts into a clean website you can publish in minutes.
                    </p>
                </div>
                <a href="{{ route('projects.create') }}" class="btn-primary">
                    <span>Create your first website</span>
                    <span class="btn-arrow" aria-hidden="true">→</span>
                </a>
            </section>
        @else
            {{-- Project Cards Grid --}}
            <section aria-label="Your websites" class="grid gap-5 sm:grid-cols-2 lg:grid-cols-3">
                @foreach ($projects as $project)
                    @php
                        $badge = $statusMap[$project->status] ?? ['label' => ucfirst(str_replace('_', ' ', (string) $project->status)), 'class' => 'badge-muted'];
                    @endphp
                    <article class="builder-card builder-card-hover flex min-w-0 flex-col justify-between gap-5 p-6">
                        <div class="space-y-3">
                            <div class="flex flex-wrap items-start justify-between gap-2">
                                <span class="{{ $badge['class'] }} px-3 py-1 text-xs">
                                    {{ $badge['label'] }}
                                </span>
                                <span class="text-xs font-semibold text-[var(--muted)]">
                                    {{ $project->created_at?->format('M j, Y') }}
                                </span>
                            </div>

                            <div class="space-y-1">
                                <h3 class="break-words text-xl font-bold text-[var(--text)]">
                                    {{ $project->business_name }}
                                </h3>
                                <p class="text-sm font-semibold text-[var(--muted)]">
                                    {{ $project->city ?: 'City not set' }}
                                </p>
                            </div>
                        </div>

                        <div class="flex flex-wrap items-center justify-between gap-2 border-t border-[var(--border)] pt-4">
                            @if ($project->site && $project->site->published_at)
                                <a
                                    href="{{ route('sites.show', $project->site->slug) }}"
                                    class="btn-quiet px-2.5 py-1.5 text-xs focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                                >
                                    View live site ↗
                                </a>
                            @else
                                <span class="text-xs font-semibold text-[var(--muted)]">In progress</span>
                            @endif

                            <a
                                href="{{ route('projects.show', $project->token) }}"
                                class="btn-secondary !min-h-[38px] !px-4 !py-1.5 !text-[13px] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                            >
                                Open
                            </a>
                        </div>
                    </article>
                @endforeach
            </section>
        @endif
    </div>
</x-layout.page-shell>
