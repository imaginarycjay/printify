@php
    $accountTypes = \App\Support\Navigation::registrationAccountTypes();
@endphp

<nav
    aria-label="{{ __('Account type') }}"
    data-theme-keep
    {{ $attributes->class(['grid grid-cols-2 gap-1 rounded-xl border border-[var(--auth-border)] bg-[var(--auth-input-bg)] p-1']) }}
>
    @foreach ($accountTypes as $accountType)
        <a
            href="{{ $accountType['href'] }}"
            @if ($accountType['current']) aria-current="page" @endif
            data-theme-keep
            class="{{ $accountType['current'] ? 'flex min-h-9 items-center justify-center rounded-lg bg-white px-3 text-xs font-semibold text-slate-900 shadow-2xs dark:bg-slate-700/90 dark:text-white' : 'flex min-h-9 items-center justify-center rounded-lg px-3 text-xs font-medium text-slate-600 transition-colors hover:text-slate-900 dark:text-slate-300 dark:hover:text-white' }}"
        >
            {{ $accountType['label'] }}
        </a>
    @endforeach
</nav>
