<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}">
    <head>
        @include('partials.head')
    </head>
    <body data-theme-keep class="pressqueue-auth min-h-svh font-sans antialiased selection:bg-blue-600 selection:text-white">
        <x-platform-header />

        <main class="flex min-h-[calc(100svh-4.75rem)] flex-col items-center justify-center px-4 py-5 sm:px-6 sm:py-8">
            <div class="w-full max-w-[448px] space-y-3">
                <div data-theme-keep class="overflow-hidden rounded-2xl border border-[var(--auth-border)] bg-[var(--auth-card)] shadow-xs">
                    <div class="p-6 sm:p-7">
                        {{ $slot }}
                    </div>

                    @isset($footer)
                        <div data-theme-keep class="border-t border-[var(--auth-border-subtle)] bg-[var(--auth-card-footer)] px-6 py-4 sm:px-7">
                            {{ $footer }}
                        </div>
                    @endisset
                </div>

                @isset($below)
                    <div class="w-full">
                        {{ $below }}
                    </div>
                @endisset

                <p data-theme-keep class="text-center text-xs text-slate-500 dark:text-slate-400">
                    &copy; {{ date('Y') }} {{ config('app.name', 'PressQueue') }}
                </p>
            </div>
        </main>

        @persist('toast')
            <flux:toast.group position="top end">
                <flux:toast />
            </flux:toast.group>
        @endpersist

        @fluxScripts
    </body>
</html>
