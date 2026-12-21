<div class="space-y-3">
    <div class="relative my-0.5">
        <div class="absolute inset-0 flex items-center" aria-hidden="true">
            <div class="w-full border-t border-[var(--auth-border)]"></div>
        </div>
        <div class="relative flex justify-center text-xs font-medium uppercase tracking-wider">
            <span data-theme-keep class="bg-[var(--auth-card)] px-3 text-slate-500 dark:text-slate-400">
                {{ __('Or') }}
            </span>
        </div>
    </div>

    <div
        x-data="{
            facebookNotice: false,
            notifyFacebook() {
                this.facebookNotice = true;
                this.$dispatch('toast-show', {
                    duration: 4500,
                    slots: {
                        heading: @js(__('Coming soon')),
                        text: @js(__('Facebook sign-in is not enabled yet. Please use Google or your email and password.')),
                    },
                    dataset: {
                        variant: 'info',
                    },
                });
            },
        }"
        class="space-y-2.5"
    >
        <a
            href="{{ route('auth.google.redirect') }}"
            data-theme-keep
            data-test="google-login-button"
            class="flex h-10 w-full items-center justify-center gap-2.5 rounded-lg border border-slate-300 bg-white px-4 text-sm font-semibold text-slate-800 transition-colors hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-slate-600 dark:bg-slate-800 dark:text-slate-100 dark:hover:bg-slate-700/80"
        >
            <svg class="size-4 shrink-0" viewBox="0 0 24 24" aria-hidden="true">
                <path fill="#4285F4" d="M22.56 12.25c0-.78-.07-1.53-.2-2.25H12v4.26h5.92c-.26 1.37-1.04 2.53-2.21 3.31v2.77h3.57c2.08-1.92 3.28-4.74 3.28-8.09z" />
                <path fill="#34A853" d="M12 23c2.97 0 5.46-.98 7.28-2.66l-3.57-2.77c-.98.66-2.23 1.06-3.71 1.06-2.86 0-5.29-1.93-6.16-4.53H2.18v2.84C3.99 20.53 7.7 23 12 23z" />
                <path fill="#FBBC05" d="M5.84 14.09c-.22-.66-.35-1.36-.35-2.09s.13-1.43.35-2.09V7.07H2.18C1.43 8.55 1 10.22 1 12s.43 3.45 1.18 4.93l2.85-2.22.81-.62z" />
                <path fill="#EA4335" d="M12 5.38c1.62 0 3.06.56 4.21 1.64l3.15-3.15C17.45 2.09 14.97 1 12 1 7.7 1 3.99 3.47 2.18 7.07l3.66 2.84c.87-2.6 3.3-4.53 6.16-4.53z" />
            </svg>
            <span>{{ __('Continue with Google') }}</span>
        </a>

        <button
            type="button"
            @click="notifyFacebook()"
            data-theme-keep
            data-test="facebook-login-button"
            class="flex h-10 w-full cursor-pointer items-center justify-center gap-2.5 rounded-lg bg-[#1877F2] px-4 text-sm font-semibold text-white transition-colors hover:bg-[#166FE5] active:bg-[#155DB8] focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#1877F2]"
        >
            <svg class="size-4 shrink-0 fill-current" viewBox="0 0 24 24" aria-hidden="true">
                <path d="M24 12.073C24 5.405 18.627 0 12 0S0 5.405 0 12.073C0 18.099 4.388 23.094 10.125 24v-8.437H7.078v-3.49h3.047V9.41c0-3.025 1.792-4.697 4.533-4.697 1.312 0 2.686.236 2.686.236v2.971H15.83c-1.491 0-1.956.931-1.956 1.886v2.267h3.328l-.532 3.49h-2.796V24C19.612 23.094 24 18.099 24 12.073z" />
            </svg>
            <span>{{ __('Connect with Facebook') }}</span>
        </button>

        <p x-show="facebookNotice" x-cloak role="status" aria-live="polite" data-theme-keep class="text-center text-xs text-slate-600 dark:text-slate-400">
            {{ __('Facebook sign-in is coming soon. Please use Google or your email and password for now.') }}
        </p>
    </div>
</div>
