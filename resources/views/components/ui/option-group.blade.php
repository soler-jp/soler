@props([
    'variant' => 'chips',
    'options' => [],
    'selected' => null,
    'wireSet' => null,
])

@php
    $isAssoc = ! empty($options)
        && array_keys($options) !== range(0, count($options) - 1);

    $items = [];
    foreach ($options as $key => $value) {
        if ($isAssoc) {
            $items[] = ['value' => $key, 'label' => $value];
        } else {
            $items[] = ['value' => $value, 'label' => $value];
        }
    }

    $containerClass = $variant === 'segmented'
        ? 'inline-flex rounded-control border border-line overflow-hidden bg-surface'
        : 'flex flex-wrap gap-2';
@endphp

<div {{ $attributes->merge(['class' => $containerClass]) }}>
    @foreach ($items as $index => $item)
        @php
            $isSelected = $selected !== null
                && (string) $selected === (string) $item['value'];

            $click = $wireSet !== null
                ? "\$set('".$wireSet."', ".json_encode($item['value']).")"
                : null;

            if ($variant === 'segmented') {
                $itemClasses = [
                    'px-3 py-2 text-sm font-medium transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus focus-visible:z-10',
                    'bg-action-primary text-action-primary-fg font-semibold' => $isSelected,
                    'text-content hover:bg-surface-muted' => ! $isSelected,
                    'border-l border-line' => $index !== 0,
                ];
            } else {
                $itemClasses = [
                    'px-3 py-1.5 text-sm font-medium rounded-control border transition focus:outline-none focus-visible:ring-2 focus-visible:ring-focus',
                    'bg-action-primary text-action-primary-fg border-transparent font-semibold' => $isSelected,
                    'bg-surface text-content border-line hover:bg-surface-muted' => ! $isSelected,
                ];
            }
        @endphp
        <button type="button"
            @if ($click) wire:click="{{ $click }}" @endif
            @class($itemClasses)>
            {{ $item['label'] }}
        </button>
    @endforeach
</div>
