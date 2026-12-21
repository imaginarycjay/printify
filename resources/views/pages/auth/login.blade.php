<x-layouts::auth :title="__('Sign in')">
    <div class="flex flex-col gap-4">
        <x-auth-header
            :title="__('Sign in to PressQueue')"
            :description="__('One sign-in for customers, print shop owners, and production staff — we’ll route you to your workspace.')"
        />

        <x-auth-feedback />

        <form
            method="POST"
            action="{{ route('login.store') }}"
            class="flex flex-col gap-3.5"
            x-data="{ submitting: false }"
            @submit="submitting = true"
            @pageshow.window="submitting = false"
        >
            @csrf

            <flux:field>
                <flux:label>{{ __('Email address') }}</flux:label>
                <flux:input
                    name="email"
                    :value="old('email')"
                    type="email"
                    required
                    autofocus
                    autocomplete="email"
                    placeholder="you@example.com"
                />
            </flux:field>

            <flux:field>
                <div class="flex items-center justify-between gap-2">
                    <flux:label>{{ __('Password') }}</flux:label>
                    @if (Route::has('password.request'))
                        <flux:link
                            data-theme-keep
                            class="text-xs font-semibold !text-blue-700 hover:!text-blue-800 dark:!text-blue-400 dark:hover:!text-blue-300"
                            :href="route('password.request')"
                        >
                            {{ __('Forgot password?') }}
                        </flux:link>
                    @endif
                </div>
                <flux:input
                    name="password"
                    type="password"
                    required
                    autocomplete="current-password"
                    :placeholder="__('Enter your password')"
                    viewable
                />
                <flux:error name="password" />
            </flux:field>

            <flux:checkbox name="remember" :label="__('Keep me signed in')" :checked="old('remember')" />

            <flux:button
                variant="primary"
                type="submit"
                data-theme-keep
                class="mt-1 w-full !bg-blue-600 !text-white font-semibold hover:!bg-blue-700 dark:hover:!bg-blue-500"
                data-test="login-button"
                x-bind:disabled="submitting"
            >
                {{ __('Sign in') }}
            </flux:button>
        </form>

        <x-auth-social-buttons />
    </div>

    <x-slot:footer>
        <p data-theme-keep class="mb-2.5 text-xs font-semibold text-slate-700 dark:text-slate-300">
            {{ __('New to PressQueue? Create an account') }}
        </p>

        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2">
            <a
                href="{{ route('register') }}"
                data-theme-keep
                class="group flex items-center justify-between gap-2.5 rounded-xl border border-slate-300/90 bg-white px-3 py-2.5 transition-colors hover:border-slate-400 hover:bg-slate-50 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-slate-700 dark:bg-slate-800/80 dark:hover:border-slate-500 dark:hover:bg-slate-800"
            >
                <span class="flex min-w-0 items-center gap-2.5">
                    <flux:icon name="user" class="size-4 shrink-0 text-slate-600 dark:text-slate-300" />
                    <span class="min-w-0">
                        <span data-theme-keep class="block text-xs font-semibold text-slate-900 dark:text-white">{{ __('Customer account') }}</span>
                        <span data-theme-keep class="block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ __('Order printing') }}</span>
                    </span>
                </span>
                <flux:icon name="arrow-right" class="size-3.5 shrink-0 text-slate-400 transition-transform group-hover:translate-x-0.5 group-hover:text-slate-700 dark:group-hover:text-slate-200" />
            </a>

            <a
                href="{{ route('owner.register') }}"
                data-theme-keep
                class="group flex items-center justify-between gap-2.5 rounded-xl border border-blue-600/35 bg-blue-50/70 px-3 py-2.5 transition-colors hover:border-blue-600/70 hover:bg-blue-100/70 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-blue-500/40 dark:bg-blue-950/40 dark:hover:border-blue-400 dark:hover:bg-blue-950/60"
            >
                <span class="flex min-w-0 items-center gap-2.5">
                    <flux:icon name="building-storefront" class="size-4 shrink-0 text-blue-700 dark:text-blue-400" />
                    <span class="min-w-0">
                        <span data-theme-keep class="block text-xs font-semibold text-blue-800 dark:text-blue-300">{{ __('Print shop owner') }}</span>
                        <span data-theme-keep class="block truncate text-[11px] text-slate-500 dark:text-slate-400">{{ __('Register your shop') }}</span>
                    </span>
                </span>
                <flux:icon name="arrow-right" class="size-3.5 shrink-0 text-blue-700 transition-transform group-hover:translate-x-0.5 dark:text-blue-400" />
            </a>
        </div>

        <p data-theme-keep class="mt-2.5 text-xs text-slate-600 dark:text-slate-400">
            {{ __('Production staff join using an invitation link sent by their shop owner.') }}
        </p>
    </x-slot:footer>
</x-layouts::auth>
