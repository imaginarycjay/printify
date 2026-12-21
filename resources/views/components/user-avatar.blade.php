@props([
    'user' => null,
    'size' => 'sm',
])

@php
    $resolvedUser = $user ?? auth()->user();
    $sizeClasses = match ($size) {
        'md' => 'size-7 text-xs font-bold',
        'lg' => 'size-8 text-xs font-extrabold',
        'xl' => 'size-11 text-xs font-bold',
        default => 'size-6 text-[11px] font-extrabold',
    };
@endphp

@if ($resolvedUser?->avatarUrl())
    <img
        src="{{ $resolvedUser->avatarUrl() }}"
        alt="{{ $resolvedUser->name }}"
        {{ $attributes->class([$sizeClasses, 'shrink-0 rounded-full object-cover border border-blue-600/40']) }}
    />
@else
    <span
        data-theme-keep
        {{ $attributes->class([$sizeClasses, 'inline-flex shrink-0 items-center justify-center rounded-full bg-slate-900 text-white dark:bg-blue-600']) }}
    >
        {{ $resolvedUser?->initials() }}
    </span>
@endif
