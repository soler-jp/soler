@props([
    'label' => null,
    'for' => null,
    'error' => null,
    'help' => null,
])

<div {{ $attributes->only('class') }}>
    @if ($label !== null)
        <label
            @if ($for) for="{{ $for }}" @endif
            class="block text-sm font-semibold text-content mb-1">
            {{ $label }}
        </label>
    @endif

    {{ $slot }}

    @if (! empty($help))
        <div class="text-xs text-content-muted mt-1">{{ $help }}</div>
    @endif

    @if (! empty($error))
        <div class="text-xs text-status-danger-fg mt-1">{{ $error }}</div>
    @endif
</div>
