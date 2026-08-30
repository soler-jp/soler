@props([
    'standard' => [],
    'ownerDraw' => [],
    'special' => [],
    'selected' => null,
    'wireSet' => null,
    'variant' => 'chips',
])

@php
    $receiptOptions = collect($standard)
        ->merge($ownerDraw)
        ->merge($special)
        ->mapWithKeys(fn ($subAccount) => [$subAccount->id => $subAccount->displayName()])
        ->all();
@endphp

<x-ui.option-group
    :variant="$variant"
    :options="$receiptOptions"
    :selected="$selected"
    :wire-set="$wireSet"
    {{ $attributes }} />
