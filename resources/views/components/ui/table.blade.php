@props([
    'variant' => 'auto',
])

@php
    $tableWidthClass = match ($variant) {
        'fill' => 'w-full min-w-max',
        default => 'w-auto min-w-max',
    };
@endphp

<div {{ $attributes->merge(['class' => 'overflow-x-auto']) }}>
    <table class="{{ $tableWidthClass }} table-auto text-sm">
        {{ $slot }}
    </table>
</div>
