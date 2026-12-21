@props([
    'status',
    'icon' => null,
])

@php
    $color = match ($status) {
        'Normal' => 'emerald',
        'Busy' => 'amber',
        'At capacity' => 'orange',
        default => 'zinc',
    };
@endphp

@if ($icon)
    <flux:badge :color="$color" size="sm" :icon="$icon" {{ $attributes }}>{{ $status }}</flux:badge>
@else
    <flux:badge :color="$color" size="sm" {{ $attributes }}>{{ $status }}</flux:badge>
@endif
