@props([
    'variant' => 'info',
])

@php
    $variantClass = match ($variant) {
        'success' => 'bg-status-success text-status-success-fg border-status-success-border',
        'warning' => 'bg-status-warning text-status-warning-fg border-status-warning-border',
        'danger'  => 'bg-status-danger text-status-danger-fg border-status-danger-border',
        default   => 'bg-status-info text-status-info-fg border-status-info-border',
    };
@endphp

<div {{ $attributes->merge(['class' => 'p-2 rounded-control border text-sm '.$variantClass]) }}>
    {{ $slot }}
</div>
