<x-layout.page-shell title="You're live! Share it with the world" step="published" :project="$project" :decor="true">
    <div
        x-data="{
            publicUrl: @js($publicUrl),
            whatsAppMessage: @js($whatsAppMessage),
            copiedUrl: false,
            copiedWhatsApp: false,
            confettiPieces: [],
            init() {
                if (window.matchMedia && window.matchMedia('(prefers-reduced-motion: reduce)').matches) {
                    return;
                }
                const colors = ['#4338F0', '#D7F55C', '#9B5CF6', '#F9A8D4'];
                this.confettiPieces = Array.from({ length: 24 }, (_, idx) => ({
                    id: idx,
                    left: `${5 + ((idx * 3.9) % 90)}%`,
                    delay: `${(idx % 6) * 70}ms`,
                    color: colors[idx % colors.length],
                    rotate: `${(idx * 37) % 360}deg`,
                }));
                setTimeout(() => { this.confettiPieces = []; }, 2600);
            },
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
        class="relative mx-auto w-full max-w-[900px] space-y-6"
    >
        {{-- Lightweight celebratory confetti burst on publish --}}
        <div x-show="confettiPieces.length > 0" aria-hidden="true" class="pointer-events-none fixed inset-x-0 top-12 z-40 h-48 overflow-hidden">
            <template x-for="piece in confettiPieces" :key="piece.id">
                <span
                    class="absolute top-0 h-3 w-2 rounded-sm animate-bounce"
                    :style="`left: ${piece.left}; background-color: ${piece.color}; animation-delay: ${piece.delay}; transform: rotate(${piece.rotate});`"
                ></span>
            </template>
        </div>

        {{-- Success Card --}}
        <section class="builder-card p-6 sm:p-8">
            <div class="flex flex-col justify-between gap-4 border-b border-[#9B5CF6]/15 pb-5 sm:flex-row sm:items-center">
                <div>
                    <span class="badge-ready">Live &amp; ready</span>
                    <h1 class="mt-2 text-3xl font-extrabold text-[#1E1B4B]">You're live! Share it with the world</h1>
                    <p class="mt-1 text-base text-[#6B6A8F]">
                        {{ $project->business_name }} · Published {{ $site->published_at?->diffForHumans() ?? 'just now' }}
                    </p>
                </div>

                <div class="rounded-[20px] border border-[#9B5CF6]/25 bg-[#F5F5FF] px-5 py-3.5 text-center">
                    <p class="text-[13px] font-bold uppercase tracking-wider text-[#4338F0]">Accuracy</p>
                    <p class="font-['Bricolage_Grotesque'] text-3xl font-extrabold text-[#1E1B4B]">{{ $summary['trust_score'] }}%</p>
                    <p class="text-[13px] font-semibold text-[#6B6A8F]">every claim checked against your facts</p>
                </div>
            </div>

            <div class="mt-5 flex flex-col gap-3 sm:flex-row sm:items-center">
                <div class="min-w-0 flex-1 rounded-2xl border border-[#9B5CF6]/25 bg-[#F5F5FF] px-4 py-3">
                    <p class="text-[13px] font-semibold uppercase tracking-wider text-[#6B6A8F]">Your website link</p>
                    <p class="mt-0.5 truncate text-base font-bold text-[#4338F0]">{{ $publicUrl }}</p>
                </div>

                <div class="flex shrink-0 flex-wrap items-center gap-2">
                    <button
                        type="button"
                        @click="copyUrl()"
                        title="Copy your live website link"
                        class="btn-secondary !min-h-[44px]"
                    >
                        <span x-show="!copiedUrl">Copy URL</span>
                        <span x-show="copiedUrl" x-cloak class="text-[#4338F0]">✓ Copied!</span>
                    </button>
                    <a
                        href="{{ $publicUrl }}"
                        target="_blank"
                        rel="noopener noreferrer"
                        class="btn-primary"
                    >
                        <span>Open live site</span>
                        <span class="btn-arrow" aria-hidden="true">↗</span>
                    </a>
                </div>
            </div>
        </section>

        {{-- Light Launch Kit (QR + WhatsApp side by side on desktop) --}}
        <section aria-labelledby="heading-launch-kit" class="space-y-4">
            <div>
                <h2 id="heading-launch-kit" class="text-2xl font-extrabold text-[#1E1B4B]">Launch Kit</h2>
                <p class="text-base text-[#6B6A8F]">Everything you need to tell people about your new site.</p>
            </div>

            <div class="grid gap-5 md:grid-cols-12">
                {{-- QR Code Card --}}
                <div class="builder-card builder-card-hover flex flex-col items-center justify-between p-6 text-center md:col-span-5">
                    <div class="space-y-1.5">
                        <h3 class="text-lg font-bold text-[#1E1B4B]">Scan QR Code</h3>
                        <p class="text-[13px] font-semibold text-[#6B6A8F]">Opens <code>/s/{{ $site->slug }}</code></p>
                    </div>

                    <div class="my-4 rounded-[20px] border border-[#9B5CF6]/25 bg-white p-4 shadow-sm">
                        {!! $qrSvg !!}
                    </div>

                    <div class="flex w-full flex-wrap items-center justify-center gap-2">
                        <a
                            href="{{ route('projects.published.qr', $project->token) }}"
                            class="btn-secondary !min-h-[40px] !px-4 !text-xs"
                        >
                            Download QR
                        </a>
                        <a
                            href="{{ route('projects.poster', $project->token) }}"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn-primary !min-h-[40px] !py-1.5 !pl-4 !pr-2 text-xs"
                        >
                            <span>Print poster / PDF</span>
                            <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">→</span>
                        </a>
                    </div>
                </div>

                {{-- WhatsApp Sharing Card --}}
                <div class="builder-card builder-card-hover flex flex-col justify-between p-6 md:col-span-7">
                    <div class="space-y-3">
                        <div>
                            <h3 class="text-lg font-bold text-[#1E1B4B]">Ready-to-copy WhatsApp message</h3>
                            <p class="text-[13px] font-semibold text-[#6B6A8F]">Written using only the details you confirmed.</p>
                        </div>

                        <label for="wa-message" class="sr-only">WhatsApp share message</label>
                        <textarea
                            id="wa-message"
                            x-model="whatsAppMessage"
                            rows="6"
                            class="w-full rounded-2xl border border-[#9B5CF6]/30 bg-[#F5F5FF]/70 p-3.5 text-sm text-[#1E1B4B] focus-visible:outline focus-visible:outline-2 focus-visible:outline-[#4338F0]"
                        ></textarea>
                    </div>

                    <div class="mt-4 flex flex-wrap items-center justify-end gap-2">
                        <button
                            type="button"
                            @click="copyWhatsApp()"
                            class="btn-secondary !min-h-[42px] !text-xs"
                        >
                            <span x-show="!copiedWhatsApp">Copy message</span>
                            <span x-show="copiedWhatsApp" x-cloak class="text-[#4338F0]">✓ Copied!</span>
                        </button>
                        <a
                            :href="`https://wa.me/?text=${encodeURIComponent(whatsAppMessage)}`"
                            target="_blank"
                            rel="noopener noreferrer"
                            class="btn-primary !min-h-[42px] !py-1.5 !pl-4 !pr-2 text-xs"
                        >
                            <span>Share on WhatsApp</span>
                            <span class="btn-arrow !h-6 !w-6 !text-xs" aria-hidden="true">↗</span>
                        </a>
                    </div>
                </div>
            </div>
        </section>

        <x-layout.step-footer
            :backHref="route('projects.editor', $project->token)"
            backLabel="Back to Editor"
            nextLabel="Open live site"
            :nextHref="$publicUrl"
            :nextExternal="true"
        >
            <x-slot:status>
                <span class="text-[#4338F0]">Published at <code>/s/{{ $site->slug }}</code></span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
