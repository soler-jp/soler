@props([
    'active' => false,
    'disabled' => false,
    'count' => null,
    'type' => 'button',
    'variant' => 'pill',
    'activeClass' => null,
    'inactiveClass' => null,
    'activeCountClass' => null,
    'inactiveCountClass' => null,
])

@php
    $isDisabled = (bool) $disabled;
    $isActive = $active && ! $isDisabled;

    $buttonClasses = match ($variant) {
        'connected' => [
            'inline-flex items-center gap-2 rounded-t-card border px-3 py-2 text-sm font-semibold transition',
            ($activeClass ?? 'relative z-10 border-line border-b-surface bg-surface text-content -mb-px shadow-card') => $isActive,
            ($inactiveClass ?? 'border-l border-y border-r-0 border-line bg-surface-muted text-content-muted hover:bg-surface hover:text-content last:border-r last:border-line') => ! $isActive && ! $isDisabled,
            'border-l border-y border-r-0 border-line bg-surface-muted text-content-muted/50 cursor-not-allowed hover:bg-surface-muted hover:text-content-muted/50 last:border-r last:border-line' => $isDisabled,
        ],
        default => [
            'inline-flex items-center gap-2 rounded-control border px-3 py-2 text-sm font-semibold transition',
            'border-transparent bg-surface text-content shadow-card' => $isActive,
            'border-transparent bg-transparent text-content-muted hover:bg-surface hover:text-content' => ! $isActive && ! $isDisabled,
            'border-transparent bg-transparent text-content-muted/50 cursor-not-allowed hover:bg-transparent hover:text-content-muted/50' => $isDisabled,
        ],
    };

    $countClasses = match ($variant) {
        'connected' => [
            'rounded-badge px-2 py-0.5 text-xs font-semibold',
            ($activeCountClass ?? 'bg-surface-muted text-content') => $isActive,
            ($inactiveCountClass ?? 'bg-surface text-content-muted') => ! $isActive,
        ],
        default => [
            'rounded-badge px-2 py-0.5 text-xs font-semibold',
            'bg-action-primary text-action-primary-fg' => $isActive,
            'bg-surface text-content-muted' => ! $isActive,
        ],
    };
@endphp

<button
    @disabled($isDisabled)
    {{ $attributes->class($buttonClasses)->merge(['type' => $type]) }}
>
    <span>{{ $slot }}</span>

    @if ($count !== null)
        <span @class($countClasses)>{{ $count }}</span>
    @endif
</button>
