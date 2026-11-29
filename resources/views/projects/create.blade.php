<x-layout.page-shell title="Let's get your business online" step="start" :decor="true">
    <div
        x-data="{
            businessName: @js(old('business_name', '')),
            submitting: false,
            glowX: 280,
            glowY: 120,
            glowActive: false
        }"
        class="space-y-6"
    >
        {{-- Start Screen Hero with mouse-follow glow (desktop only) & rounded SVG illustration --}}
        <section
            @mousemove="glowX = $event.offsetX; glowY = $event.offsetY; glowActive = true"
            @mouseleave="glowActive = false"
            class="builder-card relative overflow-hidden p-6 sm:p-8 lg:p-10"
        >
            {{-- Soft mouse-following glow (desktop only) --}}
            <div
                aria-hidden="true"
                class="pointer-events-none absolute hidden h-72 w-72 -translate-x-1/2 -translate-y-1/2 rounded-full blur-2xl transition-opacity duration-300 lg:block"
                style="background: radial-gradient(circle, var(--glow-indigo) 0%, var(--glow-lime) 65%, transparent 100%);"
                :style="`left: ${glowX}px; top: ${glowY}px; opacity: ${glowActive ? 1 : 0.65};`"
            ></div>

            <div class="relative grid items-center gap-8 lg:grid-cols-12">
                <div class="space-y-4 lg:col-span-7">
                    <span class="badge-ready">Ready in a few minutes</span>
                    <h1 class="text-3xl font-extrabold leading-[1.12] text-[var(--text)] sm:text-5xl">
                        Let's get your<br>
                        business
                        <span class="inline-block -rotate-1 rounded-full bg-[var(--highlight)] px-4 py-0.5 text-[var(--highlight-text)] shadow-sm">
                            online
                        </span>
                    </h1>
                    <p class="max-w-xl text-base text-[var(--muted)]">
                        Share what you have, even just a name. We'll shape it into a site you can be proud of.
                    </p>
                </div>

                {{-- Rounded Illustration Panel from Inline SVG Shapes --}}
                <div class="lg:col-span-5">
                    <div class="builder-surface-2 relative overflow-hidden rounded-[20px] border p-5 shadow-inner">
                        <svg viewBox="0 0 360 210" class="h-auto w-full" fill="none" role="img" aria-label="Playful preview illustration showing website cards and menu pills">
                            <circle cx="315" cy="36" r="24" fill="var(--highlight)" fill-opacity="0.85" />
                            <circle cx="38" cy="176" r="22" fill="var(--pink)" fill-opacity="0.45" />
                            <rect x="28" y="24" width="268" height="162" rx="18" fill="var(--surface)" stroke="var(--secondary)" stroke-opacity="0.4" stroke-width="2" />
                            <circle cx="48" cy="42" r="4" fill="var(--danger)" fill-opacity="0.8" />
                            <circle cx="62" cy="42" r="4" fill="var(--warn)" fill-opacity="0.85" />
                            <circle cx="76" cy="42" r="4" fill="var(--primary)" fill-opacity="0.8" />
                            <rect x="44" y="58" width="128" height="16" rx="8" fill="var(--primary)" />
                            <rect x="44" y="82" width="102" height="9" rx="4.5" fill="var(--muted)" fill-opacity="0.45" />
                            <rect x="44" y="98" width="84" height="24" rx="12" fill="var(--highlight)" />
                            <rect x="192" y="58" width="86" height="64" rx="14" fill="var(--surface-2)" stroke="var(--primary)" stroke-opacity="0.3" stroke-width="1.5" />
                            <circle cx="235" cy="84" r="14" fill="var(--secondary)" fill-opacity="0.35" />
                            <rect x="210" y="104" width="50" height="7" rx="3.5" fill="var(--primary)" fill-opacity="0.55" />
                            <rect x="44" y="138" width="72" height="28" rx="10" fill="var(--surface-2)" />
                            <rect x="124" y="138" width="72" height="28" rx="10" fill="var(--pink)" fill-opacity="0.32" />
                            <rect x="204" y="138" width="74" height="28" rx="10" fill="var(--highlight)" fill-opacity="0.65" />
                        </svg>
                    </div>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div role="alert" class="builder-alert-danger rounded-[20px] px-5 py-4 text-sm">
                <p class="font-bold">Please take a quick look at these fields:</p>
                <ul class="mt-1 list-disc pl-5 text-[13px] font-semibold">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <div class="grid items-start gap-6 lg:grid-cols-12 lg:gap-8">
            {{-- Left Column: Form --}}
            <form
                id="start-intake-form"
                action="{{ route('projects.store') }}"
                method="POST"
                enctype="multipart/form-data"
                @submit="submitting = true"
                class="builder-card min-w-0 space-y-6 p-5 sm:p-8 lg:col-span-8"
            >
                @csrf

                <div class="grid gap-5 sm:grid-cols-2">
                    <x-inputs.text-input
                        name="business_name"
                        label="Business name"
                        required
                        x-model="businessName"
                        autocomplete="organization"
                        placeholder="e.g., Serene Lotus Spa"
                        hint="The exact name customers know you by."
                    />

                    <x-inputs.text-input
                        name="city"
                        label="City"
                        autocomplete="address-level2"
                        placeholder="e.g., Pune"
                        hint="Helps us find the right local listing."
                    />
                </div>

                <fieldset class="builder-surface-2 space-y-4 rounded-[20px] border p-4 sm:p-5">
                    <legend class="px-2 font-['Bricolage_Grotesque'] text-base font-bold text-[var(--text)]">Online links (optional)</legend>

                    <div class="grid gap-4 sm:grid-cols-2">
                        <x-inputs.link-input
                            name="website_url"
                            label="Website URL"
                            platform="website"
                            placeholder="https://yourbusiness.com"
                        />

                        <x-inputs.link-input
                            name="google_business_url"
                            label="Google Business Profile link"
                            platform="google"
                            placeholder="https://maps.google.com/..."
                        />

                        <x-inputs.link-input
                            name="instagram_url"
                            label="Instagram link"
                            platform="instagram"
                            placeholder="https://instagram.com/yourhandle"
                        />

                        <x-inputs.link-input
                            name="facebook_url"
                            label="Facebook link"
                            platform="facebook"
                            placeholder="https://facebook.com/yourpage"
                        />
                    </div>

                    <div class="flex items-start gap-2.5 pt-1">
                        <input
                            id="run_web_search"
                            name="run_web_search"
                            type="checkbox"
                            value="1"
                            @checked(old('run_web_search', '1'))
                            class="mt-0.5 h-4 w-4 rounded border-[var(--border-strong)] accent-[var(--primary)]"
                        >
                        <label for="run_web_search" class="text-[13px] font-semibold text-[var(--muted)]">
                            Look online for public listings if you don't add a website or Maps link.
                        </label>
                    </div>
                </fieldset>

                <x-inputs.file-dropzone name="files" />

                <div class="flex flex-col gap-1.5">
                    <label for="pasted_text" class="text-[13px] font-semibold text-[var(--text)]">Quick notes or bio (optional)</label>
                    <p id="pasted_text-hint" class="text-[13px] font-semibold text-[var(--muted)]">Paste any extra details (hours, services, WhatsApp number, or pricing) you want on your site.</p>
                    <textarea
                        id="pasted_text"
                        name="pasted_text"
                        rows="3"
                        aria-describedby="pasted_text-hint"
                        placeholder="e.g., Open Tue–Sun 10am–8pm. Swedish massage ₹1,500. WhatsApp +91 98765 43210."
                        class="fm-control builder-input w-full rounded-2xl px-4 py-2.5 text-base"
                    >{{ old('pasted_text') }}</textarea>
                </div>

                <div class="flex flex-col-reverse items-stretch justify-between gap-3 border-t border-[var(--border)] pt-5 sm:flex-row sm:items-center">
                    <p class="text-[13px] font-semibold text-[var(--muted)]">Everything stays private under your project link.</p>
                    <button
                        type="submit"
                        :disabled="submitting || businessName.trim().length === 0"
                        :title="businessName.trim().length === 0 ? 'Enter your business name first' : ''"
                        class="btn-primary"
                    >
                        <span x-show="!submitting">Start building my site</span>
                        <span x-show="submitting" x-cloak>Starting…</span>
                        <span class="btn-arrow" aria-hidden="true">→</span>
                    </button>
                </div>
            </form>

            {{-- Right Column: Sticky "What happens next" panel --}}
            <aside class="lg:col-span-4 lg:sticky lg:top-6">
                <div class="builder-card space-y-5 p-6">
                    <div>
                        <span class="badge-ready">How it works</span>
                        <h2 class="mt-2 text-2xl font-extrabold text-[var(--text)]">What happens next</h2>
                    </div>

                    <ol class="space-y-4">
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[var(--primary-dark)] text-xs font-bold text-[var(--highlight)] shadow-sm">1</span>
                            <div>
                                <p class="text-base font-bold text-[var(--text)]">We read what you share</p>
                                <p class="text-[13px] font-semibold text-[var(--muted)]">Links, menus, photos, and notes gathered cleanly.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[var(--highlight)] text-xs font-bold text-[var(--highlight-text)] shadow-sm">2</span>
                            <div>
                                <p class="text-base font-bold text-[var(--text)]">You confirm what's right</p>
                                <p class="text-[13px] font-semibold text-[var(--muted)]">Approve prices, pick your listing, and settle mismatches.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="badge-pink flex h-8 w-8 shrink-0 items-center justify-center rounded-full text-xs font-bold shadow-sm">3</span>
                            <div>
                                <p class="text-base font-bold text-[var(--text)]">We build and publish your site</p>
                                <p class="text-[13px] font-semibold text-[var(--muted)]">Pick a theme, customize sections, and share your QR kit.</p>
                            </div>
                        </li>
                    </ol>
                </div>
            </aside>
        </div>

        <x-layout.step-footer
            nextLabel="Next: Sources"
            nextForm="start-intake-form"
            nextDisabledExpr="submitting || businessName.trim().length === 0"
            nextTooltipExpr="businessName.trim().length === 0 ? 'Enter your business name to continue.' : ''"
        >
            <x-slot:status>
                <span x-text="businessName.trim().length === 0 ? 'Add your business name to get started' : `Ready for ${businessName.trim()}`"></span>
            </x-slot:status>
        </x-layout.step-footer>
    </div>
</x-layout.page-shell>
