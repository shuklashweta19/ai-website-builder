<x-layout.page-shell title="Create your account" :showStepper="false" :decor="true">
    <div class="mx-auto w-full max-w-[960px] py-2 sm:py-6">
        <div class="grid items-stretch gap-6 lg:grid-cols-12 lg:gap-8">
            {{-- Left Brand Panel --}}
            <aside class="builder-card relative hidden overflow-hidden p-8 lg:col-span-6 lg:flex lg:flex-col lg:justify-between">
                <div aria-hidden="true" class="pointer-events-none absolute -right-12 -top-12 h-48 w-48 rounded-full blur-2xl" style="background: radial-gradient(circle, var(--glow-indigo), transparent 70%);"></div>
                <div aria-hidden="true" class="pointer-events-none absolute -bottom-10 -left-10 h-44 w-44 rounded-full blur-2xl" style="background: radial-gradient(circle, var(--glow-lime), transparent 70%);"></div>

                <div class="relative space-y-5">
                    <span class="badge-ready">Free to start</span>
                    <h2 class="text-3xl font-extrabold leading-[1.15] text-[var(--text)] xl:text-4xl">
                        Your business,
                        <span class="inline-block -rotate-1 rounded-full bg-[var(--highlight)] px-3.5 py-0.5 text-[var(--highlight-text)] shadow-sm">
                            beautifully
                        </span>
                        online
                    </h2>
                    <p class="text-base text-[var(--muted)]">
                        Create a free account to save every business website you build and revisit them from any device.
                    </p>

                    <ul class="space-y-3.5 pt-2">
                        <li class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--highlight)] text-[var(--highlight-text)] shadow-sm" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span class="text-sm font-semibold text-[var(--text)]">Save every website project under your personal dashboard</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="flex h-7 w-7 shrink-0 items-center justify-center rounded-full bg-[var(--info-soft)] text-[var(--primary-text)] shadow-sm" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span class="text-sm font-semibold text-[var(--text)]">Jump right back into editing, themes, or publishing</span>
                        </li>
                        <li class="flex items-start gap-3">
                            <span class="badge-pink flex h-7 w-7 shrink-0 items-center justify-center rounded-full shadow-sm" aria-hidden="true">
                                <svg class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                                    <path fill-rule="evenodd" d="M16.704 4.153a.75.75 0 01.143 1.052l-8 10.5a.75.75 0 01-1.127.075l-4.5-4.5a.75.75 0 011.06-1.06l3.894 3.893 7.48-9.817a.75.75 0 011.05-.143z" clip-rule="evenodd" />
                                </svg>
                            </span>
                            <span class="text-sm font-semibold text-[var(--text)]">Quick setup—just your name, email, and a strong password</span>
                        </li>
                    </ul>
                </div>

                <div class="builder-surface-2 relative mt-8 overflow-hidden rounded-[20px] border p-4">
                    <svg viewBox="0 0 320 120" class="h-auto w-full" fill="none" aria-hidden="true">
                        <circle cx="44" cy="28" r="16" fill="var(--pink)" fill-opacity="0.5" />
                        <circle cx="282" cy="92" r="20" fill="var(--highlight)" fill-opacity="0.82" />
                        <rect x="44" y="18" width="232" height="84" rx="14" fill="var(--surface)" stroke="var(--primary)" stroke-opacity="0.3" stroke-width="2" />
                        <rect x="64" y="34" width="58" height="52" rx="10" fill="var(--surface-2)" />
                        <rect x="134" y="34" width="58" height="52" rx="10" fill="var(--pink)" fill-opacity="0.28" />
                        <rect x="204" y="34" width="52" height="52" rx="10" fill="var(--highlight)" fill-opacity="0.6" />
                    </svg>
                </div>
            </aside>

            {{-- Right Form Card --}}
            <section class="flex items-center lg:col-span-6">
                <div
                    x-data="{
                        password: '',
                        confirmPassword: '',
                        showPassword: false,
                        showConfirm: false,
                        submitting: false,
                        get hasMinLen() { return this.password.length >= 8; },
                        get hasUpper() { return /[A-Z]/.test(this.password); },
                        get hasLower() { return /[a-z]/.test(this.password); },
                        get hasNumber() { return /[0-9]/.test(this.password); },
                        get score() {
                            if (this.password.length === 0) return 0;
                            let s = 0;
                            if (this.hasMinLen) s++;
                            if (this.hasUpper && this.hasLower) s++;
                            if (this.hasNumber) s++;
                            return s;
                        },
                        get strengthLabel() {
                            if (this.password.length === 0) return '';
                            if (this.score <= 1) return 'Weak';
                            if (this.score === 2) return 'Okay';
                            return 'Strong';
                        },
                        get strengthColor() {
                            if (this.score <= 1) return 'var(--danger)';
                            if (this.score === 2) return 'var(--warn)';
                            return 'var(--primary)';
                        }
                    }"
                    class="builder-card mx-auto w-full max-w-[440px] min-w-0 p-6 sm:p-8"
                >
                    <div class="mb-6 space-y-1.5">
                        <h1 class="text-2xl font-extrabold text-[var(--text)] sm:text-3xl">Create your account</h1>
                        <p class="text-sm font-semibold text-[var(--muted)]">Keep all your business websites saved in one place.</p>
                    </div>

                    <form
                        method="POST"
                        action="{{ route('register.store') }}"
                        @submit="submitting = true"
                        class="space-y-4"
                        novalidate
                    >
                        @csrf

                        <div class="flex flex-col gap-1.5">
                            <label for="name" class="text-[13px] font-semibold text-[var(--text)]">
                                Full name
                            </label>
                            <input
                                id="name"
                                name="name"
                                type="text"
                                value="{{ old('name') }}"
                                required
                                maxlength="100"
                                autofocus
                                autocomplete="name"
                                placeholder="e.g., Aarav Kulkarni"
                                @if ($errors->has('name')) aria-invalid="true" aria-describedby="name-error" @endif
                                class="fm-control builder-input min-h-[48px] w-full rounded-2xl px-4 py-2.5 text-base {{ $errors->has('name') ? '!border-[var(--danger)] !bg-[var(--danger-soft)]' : '' }}"
                            >
                            @error('name')
                                <p id="name-error" aria-live="polite" class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--danger-text)]">
                                    <span aria-hidden="true">!</span>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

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
                                    x-model="password"
                                    required
                                    autocomplete="new-password"
                                    placeholder="8+ chars, upper, lower & a number"
                                    aria-describedby="password-strength {{ $errors->has('password') ? 'password-error' : '' }}"
                                    @if ($errors->has('password')) aria-invalid="true" @endif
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

                            {{-- Live password strength hint --}}
                            <div id="password-strength" aria-live="polite" class="space-y-1.5 pt-0.5">
                                <div class="flex items-center justify-between gap-2 text-xs font-semibold">
                                    <span class="text-[var(--muted)]">Use 8+ chars with upper, lower &amp; a number</span>
                                    <span
                                        x-show="password.length > 0"
                                        x-cloak
                                        x-text="strengthLabel"
                                        :style="`color: ${score === 1 ? 'var(--danger-text)' : (score === 2 ? 'var(--warn-text)' : 'var(--primary-text)')}`"
                                        class="shrink-0 font-bold"
                                    ></span>
                                </div>
                                <div class="grid grid-cols-3 gap-1.5" aria-hidden="true">
                                    <div class="h-1.5 overflow-hidden rounded-full bg-[var(--surface-2)]">
                                        <div class="h-full rounded-full transition-all duration-200" :style="score >= 1 ? `width: 100%; background-color: ${strengthColor}` : 'width: 0%'"></div>
                                    </div>
                                    <div class="h-1.5 overflow-hidden rounded-full bg-[var(--surface-2)]">
                                        <div class="h-full rounded-full transition-all duration-200" :style="score >= 2 ? `width: 100%; background-color: ${strengthColor}` : 'width: 0%'"></div>
                                    </div>
                                    <div class="h-1.5 overflow-hidden rounded-full bg-[var(--surface-2)]">
                                        <div class="h-full rounded-full transition-all duration-200" :style="score >= 3 ? `width: 100%; background-color: ${strengthColor}` : 'width: 0%'"></div>
                                    </div>
                                </div>
                                <ul x-show="password.length > 0" x-cloak class="flex flex-wrap gap-x-3 gap-y-1 pt-0.5 text-xs font-semibold">
                                    <li :class="hasMinLen ? 'text-[var(--primary-text)]' : 'text-[var(--muted)]'">
                                        <span x-text="hasMinLen ? '✓' : '•'" aria-hidden="true"></span> 8+ chars
                                    </li>
                                    <li :class="hasUpper ? 'text-[var(--primary-text)]' : 'text-[var(--muted)]'">
                                        <span x-text="hasUpper ? '✓' : '•'" aria-hidden="true"></span> Uppercase
                                    </li>
                                    <li :class="hasLower ? 'text-[var(--primary-text)]' : 'text-[var(--muted)]'">
                                        <span x-text="hasLower ? '✓' : '•'" aria-hidden="true"></span> Lowercase
                                    </li>
                                    <li :class="hasNumber ? 'text-[var(--primary-text)]' : 'text-[var(--muted)]'">
                                        <span x-text="hasNumber ? '✓' : '•'" aria-hidden="true"></span> Number
                                    </li>
                                </ul>
                            </div>

                            @error('password')
                                <p id="password-error" aria-live="polite" class="flex items-center gap-1.5 text-[13px] font-semibold text-[var(--danger-text)]">
                                    <span aria-hidden="true">!</span>
                                    <span>{{ $message }}</span>
                                </p>
                            @enderror
                        </div>

                        <div class="flex flex-col gap-1.5">
                            <label for="password_confirmation" class="text-[13px] font-semibold text-[var(--text)]">
                                Confirm password
                            </label>
                            <div class="relative">
                                <input
                                    id="password_confirmation"
                                    name="password_confirmation"
                                    :type="showConfirm ? 'text' : 'password'"
                                    type="password"
                                    x-model="confirmPassword"
                                    required
                                    autocomplete="new-password"
                                    placeholder="Re-enter your password"
                                    class="fm-control builder-input min-h-[48px] w-full rounded-2xl py-2.5 pl-4 pr-12 text-base"
                                >
                                <button
                                    type="button"
                                    @click="showConfirm = !showConfirm"
                                    :aria-label="showConfirm ? 'Hide password confirmation' : 'Show password confirmation'"
                                    :aria-pressed="showConfirm"
                                    class="absolute right-2 top-1/2 flex h-9 w-9 -translate-y-1/2 items-center justify-center rounded-full text-[var(--muted)] transition hover:bg-[var(--surface-2)] hover:text-[var(--primary-text)] focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                                >
                                    <svg x-show="!showConfirm" class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M2 12s3-7 10-7 10 7 10 7-3 7-10 7-10-7-10-7Z" />
                                        <circle cx="12" cy="12" r="3" />
                                    </svg>
                                    <svg x-show="showConfirm" x-cloak class="h-5 w-5" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true">
                                        <path d="M9.88 9.88a3 3 0 1 0 4.24 4.24" />
                                        <path d="M10.73 5.08A10.43 10.43 0 0 1 12 5c7 0 10 7 10 7a13.16 13.16 0 0 1-1.67 2.68" />
                                        <path d="M6.61 6.61A13.526 13.526 0 0 0 2 12s3 7 10 7a9.74 9.74 0 0 0 5.39-1.61" />
                                        <line x1="2" x2="22" y1="2" y2="22" />
                                    </svg>
                                </button>
                            </div>
                        </div>

                        <div class="pt-1">
                            <button
                                type="submit"
                                :disabled="submitting"
                                class="btn-primary w-full justify-between"
                            >
                                <span x-show="!submitting" class="flex-1 text-center">Create account</span>
                                <span x-show="submitting" x-cloak class="flex flex-1 items-center justify-center gap-2">
                                    <svg class="h-4 w-4 animate-spin" viewBox="0 0 24 24" fill="none" aria-hidden="true">
                                        <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4" />
                                        <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z" />
                                    </svg>
                                    Creating account…
                                </span>
                                <span class="btn-arrow" aria-hidden="true">→</span>
                            </button>
                        </div>
                    </form>

                    <p class="mt-6 border-t border-[var(--border)] pt-5 text-center text-sm font-semibold text-[var(--muted)]">
                        Already have an account?
                        <a
                            href="{{ route('login') }}"
                            class="text-[var(--primary-text)] underline decoration-2 underline-offset-4 transition hover:opacity-80 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[var(--primary)]"
                        >
                            Log in
                        </a>
                    </p>
                </div>
            </section>
        </div>
    </div>
</x-layout.page-shell>
