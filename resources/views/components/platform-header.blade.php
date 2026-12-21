@props([
    'title' => config('app.name', 'PressQueue'),
    'subtitle' => 'Find a shop. Make it print.',
    'backUrl' => null,
    'backLabel' => null,
    'autoBack' => false,
    'breadcrumbs' => [],
    'brandUrl' => null,
])

@php
    $user = auth()->user();
    $routeName = request()->route()?->getName();
    $resolvedTarget = ($backUrl === null && $autoBack)
        ? \App\Support\Navigation::backTarget($user)
        : null;
    $resolvedBackUrl = $backUrl ?? ($resolvedTarget['url'] ?? null);
    $resolvedBackLabel = $backLabel ?? ($resolvedTarget['label'] ?? ($resolvedBackUrl ? 'Back' : null));
    $resolvedBreadcrumbs = ! empty($breadcrumbs) ? $breadcrumbs : ($resolvedTarget['breadcrumbs'] ?? []);
    $resolvedBrandUrl = $brandUrl ?? route('home');
    $navItems = \App\Support\Navigation::publicNavItems($user, $routeName, (bool) $resolvedBackUrl);
@endphp

<header {{ $attributes->class(['pq-platform-header flex flex-col gap-4 py-4 lg:flex-row lg:items-center lg:justify-between']) }}>
    <div class="flex min-w-0 items-center gap-3">
        @if ($resolvedBackUrl)
            <x-app-back-link :href="$resolvedBackUrl" :label="$resolvedBackLabel ?? 'Back'" />
        @else
            <a href="{{ $resolvedBrandUrl }}" data-theme-keep aria-label="PressQueue home" class="flex size-11 shrink-0 items-center justify-center rounded-xl border border-slate-200 bg-white shadow-xs transition-colors hover:border-blue-600 focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-blue-600 dark:border-slate-700 dark:bg-slate-800 dark:hover:border-blue-400">
                <x-app-logo-icon class="size-6" />
            </a>
        @endif
        <div class="min-w-0">
            @if (count($resolvedBreadcrumbs) > 1)
                <p class="truncate text-[11px] font-medium text-slate-500 dark:text-slate-400">
                    {{ implode(' / ', array_column($resolvedBreadcrumbs, 'label')) }}
                </p>
            @endif
            <p class="truncate text-base font-extrabold tracking-tight text-slate-900 dark:text-slate-100">{{ $title }}</p>
            <p class="truncate text-xs text-slate-600 dark:text-slate-400">{{ $subtitle }}</p>
        </div>
    </div>

    <nav aria-label="Main navigation" class="flex flex-wrap items-center gap-2 [&_a:focus-visible]:outline-2 [&_a:focus-visible]:outline-offset-4 [&_a:focus-visible]:outline-blue-700 [&_button:focus-visible]:outline-2 [&_button:focus-visible]:outline-offset-4 [&_button:focus-visible]:outline-blue-700 dark:[&_a:focus-visible]:outline-blue-400 dark:[&_button:focus-visible]:outline-blue-400">
        @foreach ($navItems as $item)
            @php
                $itemClasses = match ($item['variant']) {
                    'primary' => 'inline-flex min-h-11 items-center rounded-xl bg-blue-600 px-4 text-sm font-bold text-white transition-colors hover:bg-blue-700 dark:hover:bg-blue-500',
                    'muted' => $item['current']
                        ? 'inline-flex min-h-11 items-center rounded-xl bg-blue-50 px-3 text-sm font-semibold text-blue-700 dark:bg-blue-950/60 dark:text-blue-400'
                        : 'inline-flex min-h-11 items-center rounded-xl px-3 text-sm font-semibold text-slate-600 transition-colors hover:bg-slate-200/70 hover:text-blue-700 dark:text-slate-400 dark:hover:bg-slate-800 dark:hover:text-blue-400',
                    default => $item['current']
                        ? 'inline-flex min-h-11 items-center gap-2 rounded-xl bg-blue-50 px-3 text-sm font-semibold text-blue-700 dark:bg-blue-950/60 dark:text-blue-400'
                        : 'inline-flex min-h-11 items-center gap-2 rounded-xl px-3 text-sm font-semibold text-slate-700 transition-colors hover:bg-slate-200/70 dark:text-slate-300 dark:hover:bg-slate-800',
                };
            @endphp
            <a
                href="{{ $item['href'] }}"
                data-theme-keep
                @if ($item['current']) aria-current="page" data-current @endif
                class="{{ $itemClasses }}"
            >
                @if ($item['icon'])
                    <flux:icon :name="$item['icon']" class="size-4" />
                @endif
                {{ $item['label'] }}
            </a>
        @endforeach

        {{ $slot }}

        @auth
            <x-user-header-controls
                :user="$user"
                :show-theme-toggle="false"
                :profile-compact="true"
                :logout-compact="true"
            />
        @endauth

        <x-theme-toggle class="size-11" />
    </nav>
</header>
