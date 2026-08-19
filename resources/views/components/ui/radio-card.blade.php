@props([
    'value',
    'checked' => false,
    'label' => null,
    'description' => null,
])

<label @class([
    'flex cursor-pointer items-start gap-3 rounded-card border px-4 py-3 transition',
    'border-line bg-surface hover:bg-surface-muted' => ! $checked,
    'border-brand bg-surface-selected' => $checked,
])>
    <input
        type="radio"
        value="{{ $value }}"
        @checked($checked)
        {{ $attributes->merge(['class' => 'sr-only']) }}
    >
    <span @class([
        'mt-0.5 flex h-5 w-5 shrink-0 items-center justify-center rounded-full border-2 bg-surface',
        'border-line' => ! $checked,
        'border-brand' => $checked,
    ])>
        @if ($checked)
            <span class="h-2.5 w-2.5 rounded-full bg-brand"></span>
        @endif
    </span>
    <span class="flex-1">
        @if ($label !== null)
            <span class="block text-sm font-semibold text-content">{{ $label }}</span>
        @endif
        @if ($description !== null)
            <span class="mt-0.5 block text-xs text-content-muted">{{ $description }}</span>
        @endif
        {{ $slot }}
    </span>
</label>
