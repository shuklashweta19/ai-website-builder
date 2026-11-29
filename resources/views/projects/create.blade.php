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
                class="pointer-events-none absolute hidden h-72 w-72 -translate-x-1/2 -translate-y-1/2 rounded-full bg-gradient-to-br from-[#4338F0]/20 via-[#9B5CF6]/15 to-[#D7F55C]/25 blur-2xl transition-opacity duration-300 lg:block"
                :style="`left: ${glowX}px; top: ${glowY}px; opacity: ${glowActive ? 1 : 0.45};`"
            ></div>

            <div class="relative grid items-center gap-8 lg:grid-cols-12">
                <div class="space-y-4 lg:col-span-7">
                    <span class="badge-ready">Ready in a few minutes</span>
                    <h1 class="text-3xl font-extrabold leading-[1.12] text-[#1E1B4B] sm:text-5xl">
                        Let's get your<br>
                        business
                        <span class="inline-block -rotate-1 rounded-full bg-[#D7F55C] px-4 py-0.5 text-[#1E1B4B] shadow-sm">
                            online
                        </span>
                    </h1>
                    <p class="max-w-xl text-base text-[#6B6A8F]">
                        Share what you have, even just a name. We'll shape it into a site you can be proud of.
                    </p>
                </div>

                {{-- Rounded Illustration Panel from Inline SVG Shapes --}}
                <div class="lg:col-span-5">
                    <div class="relative overflow-hidden rounded-[20px] border border-[#9B5CF6]/25 bg-gradient-to-br from-[#F5F5FF] via-white to-[#D7F55C]/25 p-5 shadow-inner">
                        <svg viewBox="0 0 360 210" class="h-auto w-full" fill="none" role="img" aria-label="Playful preview illustration showing website cards and menu pills">
                            <circle cx="315" cy="36" r="24" fill="#D7F55C" />
                            <circle cx="38" cy="176" r="22" fill="#F9A8D4" fill-opacity="0.55" />
                            <rect x="28" y="24" width="268" height="162" rx="18" fill="#FFFFFF" stroke="#9B5CF6" stroke-opacity="0.35" stroke-width="2" />
                            <circle cx="48" cy="42" r="4" fill="#E11D48" fill-opacity="0.7" />
                            <circle cx="62" cy="42" r="4" fill="#F59E0B" fill-opacity="0.8" />
                            <circle cx="76" cy="42" r="4" fill="#4338F0" fill-opacity="0.7" />
                            <rect x="44" y="58" width="128" height="16" rx="8" fill="#4338F0" />
                            <rect x="44" y="82" width="102" height="9" rx="4.5" fill="#6B6A8F" fill-opacity="0.35" />
                            <rect x="44" y="98" width="84" height="24" rx="12" fill="#D7F55C" />
                            <rect x="192" y="58" width="86" height="64" rx="14" fill="#F5F5FF" stroke="#4338F0" stroke-opacity="0.2" stroke-width="1.5" />
                            <circle cx="235" cy="84" r="14" fill="#9B5CF6" fill-opacity="0.28" />
                            <rect x="210" y="104" width="50" height="7" rx="3.5" fill="#4338F0" fill-opacity="0.45" />
                            <rect x="44" y="138" width="72" height="28" rx="10" fill="#F5F5FF" />
                            <rect x="124" y="138" width="72" height="28" rx="10" fill="#F9A8D4" fill-opacity="0.35" />
                            <rect x="204" y="138" width="74" height="28" rx="10" fill="#D7F55C" fill-opacity="0.65" />
                        </svg>
                    </div>
                </div>
            </div>
        </section>

        @if ($errors->any())
            <div role="alert" class="rounded-[20px] border border-[#E11D48]/35 bg-rose-50 px-5 py-4 text-sm text-[#E11D48]">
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

                <fieldset class="space-y-4 rounded-[20px] border border-[#9B5CF6]/20 bg-[#F5F5FF]/65 p-4 sm:p-5">
                    <legend class="px-2 font-['Bricolage_Grotesque'] text-base font-bold text-[#1E1B4B]">Online links (optional)</legend>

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
                            class="mt-0.5 h-4 w-4 rounded border-[#9B5CF6]/40 accent-[#4338F0]"
                        >
                        <label for="run_web_search" class="text-[13px] font-semibold text-[#6B6A8F]">
                            Look online for public listings if you don't add a website or Maps link.
                        </label>
                    </div>
                </fieldset>

                <x-inputs.file-dropzone name="files" />

                <div class="flex flex-col gap-1.5">
                    <label for="pasted_text" class="text-[13px] font-semibold text-[#1E1B4B]">Quick notes or bio (optional)</label>
                    <p id="pasted_text-hint" class="text-[13px] font-semibold text-[#6B6A8F]">Paste any extra details (hours, services, WhatsApp number, or pricing) you want on your site.</p>
                    <textarea
                        id="pasted_text"
                        name="pasted_text"
                        rows="3"
                        aria-describedby="pasted_text-hint"
                        placeholder="e.g., Open Tue–Sun 10am–8pm. Swedish massage ₹1,500. WhatsApp +91 98765 43210."
                        class="fm-control w-full rounded-2xl border border-[#9B5CF6]/35 bg-white px-4 py-2.5 text-base text-[#1E1B4B] placeholder:text-[#6B6A8F]/65 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-[#4338F0]"
                    >{{ old('pasted_text') }}</textarea>
                </div>

                <div class="flex flex-col-reverse items-stretch justify-between gap-3 border-t border-[#9B5CF6]/15 pt-5 sm:flex-row sm:items-center">
                    <p class="text-[13px] font-semibold text-[#6B6A8F]">Everything stays private under your project link.</p>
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
                <div class="builder-card p-6 space-y-5">
                    <div>
                        <span class="badge-ready">How it works</span>
                        <h2 class="mt-2 text-2xl font-extrabold text-[#1E1B4B]">What happens next</h2>
                    </div>

                    <ol class="space-y-4">
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#4338F0] text-xs font-bold text-[#D7F55C] shadow-sm">1</span>
                            <div>
                                <p class="text-base font-bold text-[#1E1B4B]">We read what you share</p>
                                <p class="text-[13px] font-semibold text-[#6B6A8F]">Links, menus, photos, and notes gathered cleanly.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#D7F55C] text-xs font-bold text-[#1E1B4B] shadow-sm">2</span>
                            <div>
                                <p class="text-base font-bold text-[#1E1B4B]">You confirm what's right</p>
                                <p class="text-[13px] font-semibold text-[#6B6A8F]">Approve prices, pick your listing, and settle mismatches.</p>
                            </div>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex h-8 w-8 shrink-0 items-center justify-center rounded-full bg-[#F9A8D4]/55 text-xs font-bold text-[#1E1B4B] shadow-sm">3</span>
                            <div>
                                <p class="text-base font-bold text-[#1E1B4B]">We build and publish your site</p>
                                <p class="text-[13px] font-semibold text-[#6B6A8F]">Pick a theme, customize sections, and share your QR kit.</p>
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
