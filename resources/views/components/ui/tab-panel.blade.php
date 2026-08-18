@props([
    'variant' => 'connected-rounded',
    'size' => 'default',
    'shape' => 'default',
])

@php
    $resolvedVariant = $variant === 'pill' ? 'pill' : 'connected-rounded';
    $resolvedSize = $size === 'compact' ? 'compact' : 'default';
    $resolvedShape = $shape === 'square' ? 'square' : 'default';
    $variantClass = $resolvedVariant === 'pill' ? 'ui-tab-panel--pill' : 'ui-tab-panel--connected-rounded';
    $sizeClass = $resolvedSize === 'compact' ? 'ui-tab-panel--size-compact' : 'ui-tab-panel--size-default';
    $shapeClass = $resolvedShape === 'square' ? 'ui-tab-panel--shape-square' : 'ui-tab-panel--shape-default';
@endphp

<div {{ $attributes->class([
    'ui-tab-panel',
    $variantClass,
    $sizeClass,
    $shapeClass,
]) }}>
    {{ $slot }}
</div>
