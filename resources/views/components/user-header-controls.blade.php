@props([
    'user' => null,
    'showNotifications' => true,
    'showThemeToggle' => true,
    'showProfile' => true,
    'showLogout' => true,
    'profileSubtitle' => null,
    'profileCompact' => false,
    'logoutCompact' => false,
])

@php
    $resolvedUser = $user ?? auth()->user();
@endphp

@if ($showNotifications)
    <livewire:notification-bell />
@endif

@if ($showThemeToggle)
    <x-theme-toggle />
@endif

@if ($showProfile && $resolvedUser)
    @if ($profileCompact)
        <a
            href="{{ route('profile.edit') }}"
            data-theme-keep
            aria-label="Account settings"
            title="Account settings"
            class="flex size-11 items-center justify-center rounded-full border border-slate-200 bg-white text-xs font-bold text-blue-700 transition-colors hover:border-blue-600 dark:border-slate-700 dark:bg-slate-900 dark:text-blue-400 dark:hover:border-blue-400"
        >
            @if ($resolvedUser->avatarUrl())
                <img src="{{ $resolvedUser->avatarUrl() }}" alt="{{ $resolvedUser->name }}" class="size-full rounded-full object-cover" />
            @else
                {{ $resolvedUser->initials() }}
            @endif
        </a>
    @else
        <a
            href="{{ route('profile.edit') }}"
            wire:navigate
            data-theme-keep
            title="Account Settings"
            class="group flex items-center gap-2 rounded-xl border border-slate-200 bg-white px-2.5 py-1.5 transition-colors hover:border-blue-600 dark:border-slate-800 dark:bg-slate-900 dark:hover:border-blue-400 cursor-pointer"
        >
            <x-user-avatar :user="$resolvedUser" size="sm" />
            @if ($profileSubtitle)
                <div class="hidden md:block leading-tight text-left">
                    <p class="text-xs font-bold text-slate-800 group-hover:text-blue-700 dark:text-slate-200 dark:group-hover:text-blue-400 transition-colors">{{ $resolvedUser->name }}</p>
                    <p class="text-[9px] font-semibold uppercase text-slate-500 dark:text-slate-400">{{ $profileSubtitle }}</p>
                </div>
            @else
                <span class="hidden sm:inline text-xs font-bold text-slate-800 group-hover:text-blue-700 dark:text-slate-200 dark:group-hover:text-blue-400 transition-colors">{{ $resolvedUser->name }}</span>
                <flux:icon name="cog-6-tooth" class="size-3.5 text-slate-400 group-hover:text-blue-600 dark:group-hover:text-blue-400" />
            @endif
        </a>
    @endif
@endif

@if ($showLogout && $resolvedUser)
    <form method="POST" action="{{ route('logout') }}" class="inline-flex items-center">
        @csrf
        @if ($logoutCompact)
            <button
                type="submit"
                aria-label="Log out"
                title="Log out"
                class="flex size-11 cursor-pointer items-center justify-center rounded-xl text-slate-500 transition-colors hover:bg-rose-500/10 hover:text-rose-600 dark:text-slate-400 dark:hover:text-rose-400"
            >
                <flux:icon name="arrow-right-start-on-rectangle" class="size-5" />
            </button>
        @else
            <button
                type="submit"
                title="Log Out"
                class="inline-flex min-h-9 cursor-pointer items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-2.5 sm:px-3 py-1.5 text-xs font-bold text-rose-700 transition-colors hover:border-rose-300 hover:bg-rose-50 dark:border-slate-800 dark:bg-slate-900 dark:text-rose-300 dark:hover:border-rose-500/40 dark:hover:bg-rose-950/60"
            >
                <flux:icon name="arrow-right-start-on-rectangle" class="size-3.5" />
                <span class="hidden sm:inline">Log Out</span>
            </button>
        @endif
    </form>
@endif
