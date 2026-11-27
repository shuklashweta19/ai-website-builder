<x-layout.page-shell title="Start your website" step="start">
    <div class="mx-auto max-w-3xl">
        <div class="mb-6">
            <h1 class="text-2xl font-bold tracking-tight text-fm-text sm:text-3xl">Share what your business already has</h1>
            <p class="mt-2 text-sm text-fm-muted">
                Add your links, PDFs, or menu photos. We read each source transparently and never invent phone numbers, prices, or claims.
            </p>
        </div>

        @if ($errors->any())
            <div role="alert" class="mb-6 rounded-xl border border-fm-danger/30 bg-rose-50 px-4 py-3 text-sm text-fm-danger">
                <p class="font-semibold">Please fix the highlighted fields before continuing:</p>
                <ul class="mt-1 list-disc pl-5 text-xs">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form
            action="{{ route('projects.store') }}"
            method="POST"
            enctype="multipart/form-data"
            x-data="{ submitting: false }"
            @submit="submitting = true"
            class="space-y-6 rounded-xl border border-fm-primary/10 bg-fm-surface p-6 shadow-sm sm:p-8"
        >
            @csrf

            <div class="grid gap-5 sm:grid-cols-2">
                <x-inputs.text-input
                    name="business_name"
                    label="Business name"
                    required
                    autocomplete="organization"
                    placeholder="e.g., Serene Lotus Spa"
                    hint="The exact name customers know you by."
                />

                <x-inputs.text-input
                    name="city"
                    label="City"
                    autocomplete="address-level2"
                    placeholder="e.g., Pune"
                    hint="Helps distinguish businesses with similar names."
                />
            </div>

            <fieldset class="space-y-4 rounded-xl border border-fm-text/10 bg-fm-bg/40 p-4 sm:p-5">
                <legend class="px-1.5 text-sm font-bold text-fm-text">Online links (optional)</legend>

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
                        class="mt-0.5 h-4 w-4 rounded border-fm-text/30 accent-fm-primary"
                    >
                    <label for="run_web_search" class="text-xs font-medium text-fm-muted">
                        Also search Google via Gemini to find matching public listings if no Google Business link is provided.
                    </label>
                </div>
            </fieldset>

            <x-inputs.file-dropzone name="files" />

            <div class="flex flex-col gap-1.5">
                <label for="pasted_text" class="text-sm font-semibold text-fm-text">Quick notes or bio (optional)</label>
                <p id="pasted_text-hint" class="text-xs text-fm-muted">Paste any extra details (hours, services, WhatsApp number, or pricing) you want included right away.</p>
                <textarea
                    id="pasted_text"
                    name="pasted_text"
                    rows="3"
                    aria-describedby="pasted_text-hint"
                    placeholder="e.g., Open Tue–Sun 10am–8pm. Swedish massage ₹1,500. WhatsApp +91 98765 43210."
                    class="fm-control w-full rounded-xl border border-fm-text/20 bg-white px-3.5 py-2.5 text-base text-fm-text placeholder:text-fm-muted/60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-1 focus-visible:outline-fm-primary"
                >{{ old('pasted_text') }}</textarea>
            </div>

            <div class="flex flex-col-reverse items-stretch justify-between gap-3 border-t border-fm-text/10 pt-5 sm:flex-row sm:items-center">
                <p class="text-xs text-fm-muted">Your files are saved privately under this project token.</p>
                <button
                    type="submit"
                    :disabled="submitting"
                    class="inline-flex min-h-[48px] items-center justify-center gap-2 rounded-xl bg-fm-primary px-6 py-3 text-sm font-bold text-white shadow-sm transition hover:bg-fm-primary/90 disabled:cursor-not-allowed disabled:opacity-60 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-fm-primary"
                >
                    <span x-show="!submitting">Collect &amp; Read Sources</span>
                    <span x-show="submitting" x-cloak class="inline-flex items-center gap-2">
                        <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                            <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                            <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                        </svg>
                        Starting…
                    </span>
                </button>
            </div>
        </form>
    </div>
</x-layout.page-shell>
