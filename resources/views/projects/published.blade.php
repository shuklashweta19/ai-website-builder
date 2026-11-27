<x-layout.page-shell title="Published" step="published" :project="$project">
    <div
        x-data="{
            publicUrl: @js($publicUrl),
            whatsAppMessage: @js($whatsAppMessage),
            copiedUrl: false,
            copiedWhatsApp: false,
            copyUrl() {
                navigator.clipboard?.writeText(this.publicUrl);
                this.copiedUrl = true;
                setTimeout(() => { this.copiedUrl = false; }, 2000);
            },
            copyWhatsApp() {
                navigator.clipboard?.writeText(this.whatsAppMessage);
                this.copiedWhatsApp = true;
                setTimeout(() => { this.copiedWhatsApp = false; }, 2000);
            }
        }"
        class="mx-auto max-w-4xl space-y-6"
    >
        {{-- Success Card --}}
        <section class="rounded-xl border border-emerald-300 bg-fm-surface p-6 shadow-sm sm:p-8">
            <div class="flex flex-col justify-between gap-4 border-b border-fm-text/10 pb-5 sm:flex-row sm:items-center">
                <div>
                    <span class="inline-flex items-center gap-1.5 rounded-full bg-emerald-100 px-3 py-1 text-xs font-bold text-emerald-800">
                        Live &amp; published
                    </span>
                    <h1 class="mt-2 text-2xl font-bold text-fm-text">{{ $project->business_name }} is online</h1>
                    <p class="mt-1 text-xs text-fm-muted">
                        Published {{ $site->published_at?->diffForHumans() ?? 'just now' }} · Theme: Fresh Minimal
                    </p>
                </div>

                <div class="rounded-xl border border-fm-primary/20 bg-fm-primary-soft/50 px-4 py-3 text-center">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-fm-primary">Trust Score</p>
                    <p class="text-2xl font-bold text-fm-text">{{ $summary['trust_score'] }}%</p>
                    <p class="text-[11px] text-fm-muted">claims verified</p>
                </div>
            </div>

            <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="flex-1 rounded-xl border border-fm-text/15 bg-fm-bg px-4 py-3">
                    <p class="text-[11px] font-bold uppercase tracking-wider text-fm-muted">Public website URL</p>
                    <p class="mt-0.5 truncate text-sm font-bold text-fm-primary">{{ $publicUrl }}</p>
                </div>

                <div class="flex flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="copyUrl()"
                        class="min-h-[44px] rounded-xl border border-fm-text/20 bg-white px-4 py-2 text-xs font-bold text-fm-text hover:bg-fm-bg"
                    >
                        <span x-show="!copiedUrl">Copy URL</span>
                        <span x-show="copiedUrl" x-cloak class="text-fm-primary">Copied!</span>
                    </button>
                    <a
                        href="{{ $publicUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="inline-flex min-h-[44px] items-center rounded-xl bg-fm-primary px-5 py-2 text-xs font-bold text-white shadow-sm hover:bg-fm-primary/90"
                    >
                        Open live site ↗
                    </a>
                </div>
            </div>

            <div class="mt-4 flex flex-wrap items-center justify-between gap-2 text-xs">
                <a href="{{ route('projects.editor', $project->token) }}" class="font-semibold text-fm-primary hover:underline">
                    ← Edit website again
                </a>
                <a href="{{ route('projects.review', $project->token) }}" class="text-fm-muted hover:text-fm-text">
                    Review confirmed facts
                </a>
            </div>
        </section>

        {{-- Light Launch Kit --}}
        <section aria-labelledby="heading-launch-kit" class="space-y-4">
            <div>
                <h2 id="heading-launch-kit" class="text-lg font-bold text-fm-text">Launch Kit</h2>
                <p class="text-xs text-fm-muted">Share your verified website with customers in person or on WhatsApp.</p>
            </div>

            <div class="grid gap-5 md:grid-cols-12">
                {{-- QR Code Card --}}
                <div class="flex flex-col items-center justify-between rounded-xl border border-fm-primary/15 bg-fm-surface p-6 text-center shadow-sm md:col-span-5">
                    <div class="space-y-2">
                        <h3 class="text-sm font-bold text-fm-text">Scan QR Code</h3>
                        <p class="text-xs text-fm-muted">Links directly to <code>/s/{{ $site->slug }}</code></p>
                    </div>

                    <div class="my-4 rounded-2xl border border-fm-primary/15 bg-white p-4 shadow-sm">
                        {!! $qrSvg !!}
                    </div>

                    <div class="flex flex-wrap items-center justify-center gap-2 w-full">
                        <a
                            href="{{ route('projects.published.qr', $project->token) }}"
                            class="inline-flex min-h-[40px] items-center rounded-xl border border-fm-primary/30 bg-fm-primary-soft/45 px-4 py-2 text-xs font-bold text-fm-primary hover:bg-fm-primary-soft"
                        >
                            Download QR (SVG)
                        </a>
                        <a
                            href="{{ route('projects.poster', $project->token) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-[40px] items-center rounded-xl bg-fm-primary px-4 py-2 text-xs font-bold text-white hover:bg-fm-primary/90"
                        >
                            Print poster / PDF
                        </a>
                    </div>
                </div>

                {{-- WhatsApp Sharing Card --}}
                <div class="flex flex-col justify-between rounded-xl border border-fm-primary/15 bg-fm-surface p-6 shadow-sm md:col-span-7">
                    <div class="space-y-3">
                        <div>
                            <h3 class="text-sm font-bold text-fm-text">Ready-to-copy WhatsApp message</h3>
                            <p class="text-xs text-fm-muted">Built strictly from your confirmed facts and public URL.</p>
                        </div>

                        <label for="wa-message" class="sr-only">WhatsApp share message</label>
                        <textarea
                            id="wa-message"
                            x-model="whatsAppMessage"
                            rows="6"
                            class="w-full rounded-xl border border-fm-text/15 bg-fm-bg/60 p-3.5 text-sm text-fm-text focus-visible:outline focus-visible:outline-2 focus-visible:outline-fm-primary"
                        ></textarea>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="copyWhatsApp()"
                            class="min-h-[42px] rounded-xl border border-fm-text/20 bg-white px-4 py-2 text-xs font-bold text-fm-text hover:bg-fm-bg"
                        >
                            <span x-show="!copiedWhatsApp">Copy message</span>
                            <span x-show="copiedWhatsApp" x-cloak class="text-fm-primary">Copied message!</span>
                        </button>
                        <a
                            :href="`https://wa.me/?text=${encodeURIComponent(whatsAppMessage)}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="inline-flex min-h-[42px] items-center rounded-xl bg-fm-primary px-5 py-2 text-xs font-bold text-white hover:bg-fm-primary/90"
                        >
                            Share on WhatsApp ↗
                        </a>
                    </div>
                </div>
            </div>
        </section>
    </div>
</x-layout.page-shell>
