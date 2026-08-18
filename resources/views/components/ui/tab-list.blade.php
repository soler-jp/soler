@props([
    'variant' => 'connected-rounded',
    'size' => 'default',
    'shape' => 'default',
])

@php
    $resolvedVariant = $variant === 'pill' ? 'pill' : 'connected-rounded';
    $resolvedSize = $size === 'compact' ? 'compact' : 'default';
    $resolvedShape = $shape === 'square' ? 'square' : 'default';
    $variantClass = $resolvedVariant === 'pill' ? 'ui-tab-list--pill' : 'ui-tab-list--connected-rounded';
    $sizeClass = $resolvedSize === 'compact' ? 'ui-tab-list--size-compact' : 'ui-tab-list--size-default';
    $shapeClass = $resolvedShape === 'square' ? 'ui-tab-list--shape-square' : 'ui-tab-list--shape-default';
@endphp

<div {{ $attributes->class([
    'ui-tab-list',
    $variantClass,
    $sizeClass,
    $shapeClass,
]) }}>
    {{ $slot }}
</div>
