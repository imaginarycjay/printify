@props([
    'title',
    'subtitle' => null,
    'subtitleClass' => 'text-[11px] text-slate-600 dark:text-slate-400 truncate',
    'badge' => null,
    'icon' => null,
    'iconClasses' => 'border-blue-200 bg-blue-50 text-blue-700 dark:border-blue-800 dark:bg-blue-950/60 dark:text-blue-300',
    'showBrandLogo' => false,
    'backUrl' => null,
    'backLabel' => 'Back',
    'backNavigate' => true,
    'maxWidth' => 'max-w-6xl',
    'fullWidth' => false,
])

<header {{ $attributes->class(['w-full pq-topbar sticky top-0 z-30']) }}>
    <div class="{{ $fullWidth ? 'w-full px-4 sm:px-8' : $maxWidth.' mx-auto px-4 sm:px-6' }} flex flex-wrap items-center justify-between gap-3 py-3.5">
        <div class="flex min-w-0 max-w-full flex-wrap items-center gap-3">
            @if ($backUrl)
                <x-app-back-link :href="$backUrl" :label="$backLabel" :navigate="$backNavigate" />
            @elseif ($showBrandLogo)
                <span data-theme-keep class="flex size-10 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white shadow-xs dark:border-slate-700 dark:bg-slate-800">
                    <x-app-logo-icon class="size-6" />
                </span>
            @endif

            @if ($icon)
                <span class="hidden sm:flex size-10 shrink-0 items-center justify-center rounded-xl border {{ $iconClasses }}">
                    <flux:icon :name="$icon" class="size-5" />
                </span>
            @endif

            <div class="min-w-0">
                <div class="flex items-center gap-2">
                    <h1 class="truncate text-sm sm:text-base font-extrabold tracking-tight text-slate-900 dark:text-slate-100">
                        {{ $title }}
                    </h1>
                    @if ($badge)
                        <span class="pq-badge-brand shrink-0">{{ $badge }}</span>
                    @endif
                </div>
                @if ($subtitle)
                    <p class="{{ $subtitleClass }}">{{ $subtitle }}</p>
                @endif
            </div>
        </div>

        <div class="flex flex-wrap items-center gap-2 sm:gap-2.5 max-w-full">
            {{ $slot }}
        </div>
    </div>
</header>
