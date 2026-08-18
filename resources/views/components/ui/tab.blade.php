@props([
    'active' => false,
    'disabled' => false,
    'count' => null,
    'type' => 'button',
    'variant' => 'connected-rounded',
    'size' => 'default',
    'shape' => 'default',
    'activeClass' => null,
    'inactiveClass' => null,
    'activeCountClass' => null,
    'inactiveCountClass' => null,
])

@php
    $isDisabled = (bool) $disabled;
    $isActive = $active && ! $isDisabled;
    $resolvedVariant = $variant === 'pill' ? 'pill' : 'connected-rounded';
    $resolvedSize = $size === 'compact' ? 'compact' : 'default';
    $resolvedShape = $shape === 'square' ? 'square' : 'default';
    $resolvedState = $isDisabled ? 'disabled' : ($isActive ? 'active' : 'inactive');
    $variantClass = $resolvedVariant === 'pill' ? 'ui-tab--pill' : 'ui-tab--connected-rounded';
    $sizeClass = $resolvedSize === 'compact' ? 'ui-tab--size-compact' : 'ui-tab--size-default';
    $shapeClass = $resolvedShape === 'square' ? 'ui-tab--shape-square' : 'ui-tab--shape-default';
    $stateClass = match ($resolvedState) {
        'active' => 'ui-tab--active',
        'disabled' => 'ui-tab--disabled',
        default => 'ui-tab--inactive',
    };
    $countVariantClass = $resolvedVariant === 'pill' ? 'ui-tab__count--pill' : 'ui-tab__count--connected-rounded';
    $countStateClass = $isActive ? 'ui-tab__count--active' : 'ui-tab__count--inactive';
@endphp

<button
    @disabled($isDisabled)
    {{ $attributes->class([
        'ui-tab',
        $variantClass,
        $sizeClass,
        $shapeClass,
        $stateClass,
        $activeClass => $isActive && $activeClass !== null,
        $inactiveClass => ! $isActive && ! $isDisabled && $inactiveClass !== null,
    ])->merge(['type' => $type]) }}
>
    <span>{{ $slot }}</span>

    @if ($count !== null)
        <span
            @class([
                'ui-tab__count',
                $countVariantClass,
                $countStateClass,
                $activeCountClass => $isActive && $activeCountClass !== null,
                $inactiveCountClass => ! $isActive && $inactiveCountClass !== null,
            ])
        >{{ $count }}</span>
    @endif
</button>
