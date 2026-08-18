@props([
    'variant' => 'pill',
])

@php
    $baseClass = match ($variant) {
        'connected' => 'rounded-b-card border-x border-b border-line bg-surface p-4',
        default => 'mt-2 rounded-card border border-line bg-surface p-4',
    };
@endphp

<div {{ $attributes->merge(['class' => $baseClass]) }}>
    {{ $slot }}
</div>
