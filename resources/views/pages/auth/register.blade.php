<x-layouts::auth :title="__('Create customer account')">
    <div class="flex flex-col gap-4">
        <x-auth-account-type-switcher />

        <x-auth-header
            :title="__('Create your customer account')"
            :description="__('Browse approved print shops, upload files, and follow every stage to pickup.')"
        />

        <x-auth-feedback />

        <form
            method="POST"
            action="{{ route('register.store') }}"
            class="flex flex-col gap-3.5"
            x-data="{ submitting: false }"
            @submit="submitting = true"
            @pageshow.window="submitting = false"
        >
            @csrf

            <flux:field>
                <flux:label>{{ __('Full name') }}</flux:label>
                <flux:input
                    name="name"
                    :value="old('name')"
                    type="text"
                    required
                    autofocus
                    autocomplete="name"
                    placeholder="Juan Dela Cruz"
                />
                <flux:error name="name" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Email address') }}</flux:label>
                <flux:input
                    name="email"
                    :value="old('email')"
                    type="email"
                    required
                    autocomplete="email"
                    placeholder="you@example.com"
                />
                <flux:error name="email" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Password') }}</flux:label>
                <flux:input
                    name="password"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="__('Create a password')"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />
                <flux:error name="password" />
            </flux:field>

            <flux:field>
                <flux:label>{{ __('Confirm password') }}</flux:label>
                <flux:input
                    name="password_confirmation"
                    type="password"
                    required
                    autocomplete="new-password"
                    :placeholder="__('Re-enter your password')"
                    passwordrules="{{ \Illuminate\Validation\Rules\Password::defaults()->toPasswordRulesString() }}"
                    viewable
                />
                <flux:error name="password_confirmation" />
            </flux:field>

            <flux:button
                variant="primary"
                type="submit"
                data-theme-keep
                class="mt-1 w-full !bg-blue-600 !text-white font-semibold hover:!bg-blue-700 dark:hover:!bg-blue-500"
                data-test="register-user-button"
                x-bind:disabled="submitting"
            >
                {{ __('Create customer account') }}
            </flux:button>
        </form>

        <x-auth-social-buttons />
    </div>

    <x-slot:footer>
        <div data-theme-keep class="text-center text-sm text-slate-600 dark:text-slate-300">
            <span>{{ __('Already have an account?') }}</span>
            <flux:link
                data-theme-keep
                class="ms-1 font-semibold !text-blue-700 hover:!text-blue-800 dark:!text-blue-400 dark:hover:!text-blue-300"
                :href="route('login')"
            >
                {{ __('Sign in') }}
            </flux:link>
        </div>
    </x-slot:footer>
</x-layouts::auth>
