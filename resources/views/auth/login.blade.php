<x-layout.page-shell title="Log in" :showStepper="false" :decor="true">
    <div class="mx-auto w-full max-w-[960px] py-2 sm:py-6">
        <div class="grid items-stretch gap-6 lg:grid-cols-12 lg:gap-8">
            {{-- Left Brand Panel --}}
            <aside class="builder-card relative hidden overflow-hidden p-8 lg:col-span-6 lg:flex lg:flex-col lg:justify-between">
                <div aria-hidden="true" class="pointer-events-none absolute -right-12 -top-12 h-48 w-48 rounded-full blur-2xl" style="background: radial-gradient(circle, var(--glow-indigo), transparent 70%);"></div>
                <div aria-hidden="true" class="pointer-events-none absolute -bottom-10 -left-10 h-44 w-44 rounded-full blur-2xl" style="background: radial-gradient(circle, var(--glow-lime), transparent 70%);"></div>

                <div class="relative space-y-5">
                    <span class="badge-ready">Welcome back</span>
                    <h2 class="text-3xl font-extrabold leading-[1.15] text-[var(--text)] xl:text-4xl">
                        Your business,
                        <span class="inline-block -rotate-1 rounded-full bg-[var(--highlight)] px-3.5 py-0.5 text-[var(--highlight-text)] shadow-sm">
                            beautifully
                        </span>
                        online
                    </h2>
                    <p class="text-base text-[var(--muted)]">
                        Sign in to keep track of every website you build, edit sections anytime, and share your published link.
                    </p>

                    <ul class="space-y-3.5 pt-2">
                        <li class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--highlight)] text-[var(--highlight-text)] shadow-sm" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span class="text-sm font-semibold text-[var(--text)]">All your business websites organized in one dashboard</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--info-soft)] text-[var(--primary-text)] shadow-sm" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span class="text-sm font-semibold text-[var(--text)]">Built strictly from facts you confirm—zero guesswork</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="badge-pink flex h-7 w-7 shrink-0 items-center justify-center rounded-full shadow-sm" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span class="text-sm font-semibold text-[var(--text)]">Guest project links keep working without signing in</span>
                        </li>
                    </ul>
                </div>

                <div class="builder-surface-2 relative mt-8 overflow-hidden rounded-[20px] border p-4">
                    <svg viewBox="0 0 320 120" class="h-auto w-full" fill="none" aria-hidden="true">
                        <circle cx="282" cy="26" r="18" fill="var(--highlight)" fill-opacity="0.85" />
                        <circle cx="28" cy="96" r="16" fill="var(--pink)" fill-opacity="0.5" />
                        <rect x="24" y="16" width="236" height="88" rx="14" fill="var(--surface)" stroke="var(--secondary)" stroke-opacity="0.38" stroke-width="2" />
                        <rect x="42" y="34" width="110" height="12" rx="6" fill="var(--primary)" />
                        <rect x="42" y="54" width="82" height="8" rx="4" fill="var(--muted)" fill-opacity="0.4" />
                        <rect x="42" y="72" width="66" height="18" rx="9" fill="var(--highlight)" />
                        <rect x="176" y="34" width="66" height="56" rx="12" fill="var(--surface-2)" stroke="var(--primary)" stroke-opacity="0.28" stroke-width="1.5" />
                        <circle cx="209" cy="56" r="10" fill="var(--secondary)" fill-opacity="0.35" />
                        <rect x="190" y="72" width="38" height="6" rx="3" fill="var(--primary)" fill-opacity="0.55" />
                    </svg>
                </div>
            </aside>

            {{-- Right Form Card --}}
            <section class="flex items-center lg:col-span-6">
                <div
                    x-data="{ showPassword: false, submitting: false }"
                    class="builder-card mx-auto w-full max-w-[440px] min-w-0 p-6 sm:p-8"
                >
                    <div class="mb-6 space-y-1.5">
                        <h1 class="text-2xl font-extrabold text-[var(--text)] sm:text-3xl">Log in</h1>
                        <p class="text-sm font-semibold text-[var(--muted)]">Pick up where you left off with your websites.</p>
                    </div>

                    @if ($errors->any())
                        <div
                            role="alert"
                            aria-live="assertive"
                            class="builder-alert-danger mb-5 flex items-start gap-2.5 rounded-2xl px-4 py-3 text-[13px] font-semibold"
                        >
                            <svg class="mt-0.5 h-4 w-4 shrink-0" viewBox="0 0 20 20" fill="currentColor" aria-hidden="true">
                                <path fill-rule="evenodd" d="M18 10a8 8 0 11-16 0 8 8 0 0116 0zm-8-5a.75.75 0 01.75.75v4.5a.75.75 0 01-1.5 0v-4.5A.75.75 0 0110 5zm0 10a1 1 0 100-2 1 1 0 000 2z" clip-rule="evenodd" />
                            </svg>
                            <span>{{ $errors->first() }}</span>
                        </div>
                    @endif

                    <form
                        method="POST"
                        action="{{ route('login.store') }}"
                        @submit="submitting = true"
                        class="space-y-5"
                        novalidate
                    >
                        @csrf

                        <div class="flex flex-col gap-1.5">
                            <label for="email" class="text-[13px] font-semibold text-[var(--text)]">
                                Email address
                            </label>
                            <input
                                id="email"
                                name="email"
                                type="email"
                                value="{{ old('email') }}"
                                required
                                autofocus
                                autocomplete="email"
                                placeholder="you@example.com"
                                @if ($errors->has('email')) aria-invalid="true" aria-describedby="email-error" @endif
                                class="fm-control builder-input min-h-[48px] w-full rounded-2xl px-4 py-2.5 text-base {{ $errors->has('email') ? '!border-[var(--danger)] !bg-[var(--danger-soft)]' : '' }}"
                            >
                            @error('email')
                                <p id="email-error" aria-live="polite" class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--danger-text)]">
                                    <span aria-hidden="true">!</span>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="password" class="text-[13px] font-semibold text-[var(--text)]">
                                Password
                            </label>
                            <div class="relative">
                                <input
                                    id="password"
                                    name="password"
                                    :type="showPassword ? 'text' : 'password'"
                                    type="password"
                                    required
                                    autocomplete="current-password"
                                    placeholder="Enter your password"
                                    @if ($errors->has('password')) aria-invalid="true" aria-describedby="password-error" @endif
                                    class="fm-control builder-input min-h-[48px] w-full rounded-2xl py-2.5 pl-4 pr-12 text-base {{ $errors->has('password') ? '!border-[var(--danger)] !bg-[var(--danger-soft)]' : '' }}"
                                >
                                <button
                                    type="button"
                                    @click="showPassword = !showPassword"
                                    :aria-label="showPassword ? 'Hide password' : 'Show password'"
                                    :aria-pressed="showPassword"
                                    class="absolute right-2 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full text-[var(--muted)] transition hover:bg-[var(--surface-2)] hover:text-[var(--primary-text)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                                >
                                    <svg x-show="!showPassword" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <svg x-show="showPassword" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
                                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                                        <line x1="2" x2="22" y1="2" y2="22" />
                                    </svg>
                                </button>
                            </div>
                            @error('password')
                                <p id="password-error" aria-live="polite" class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--danger-text)]">
                                    <span aria-hidden="true">!</span>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        <div class="flex items-center gap-2.5">
                            <input
                                id="remember"
                                name="remember"
                                type="checkbox"
                                value="1"
                                @checked(old('remember'))
                                class="h-4 w-4 rounded border-[var(--border-strong)] accent-[var(--primary)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                            >
                            <label for="remember" class="cursor-pointer text-[13px] font-semibold text-[var(--muted)]">
                                Remember me on this device
                            </label>
                        </div>

                        <button
                            type="submit"
                            :disabled="submitting"
                            class="btn-primary w-full justify-between"
                        >
                            <span x-show="!submitting" class="flex-1 text-center">Log in</span>
                            <span x-show="submitting" x-cloak class="flex flex-1 items-center justify-center gap-2">
                                <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                </svg>
                                Logging in…
                            </span>
                            <span class="btn-arrow" aria-hidden="true">→</span>
                        </button>
                    </form>

                    <p class="mt-6 border-t border-[var(--border)] pt-5 text-center text-sm font-semibold text-[var(--muted)]">
                        New here?
                        <a
                            href="{{ route('register') }}"
                            class="text-[var(--primary-text)] underline decoration-2 underline-offset-4 transition hover:opacity-80 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                        >
                            Create an account
                        </a>
                    </p>
                </div>
            </section>
        </div>
    </div>
</x-layout.page-shell>
