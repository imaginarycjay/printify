@props(['offering'])

@php
    $paused = $offering->isPaused();
    $status = $paused ? 'Paused' : $offering->workload();
@endphp

<x-workload-badge :status="$status" :icon="$paused ? 'pause-circle' : 'signal'" {{ $attributes }} />
