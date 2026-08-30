@props([
    'accounts' => [],
    'selected' => null,
    'wireSet' => null,
    'variant' => 'chips',
])

@php
    $paymentOptions = collect($accounts)
        ->flatMap(fn ($account) => $account->subAccounts)
        ->mapWithKeys(fn ($subAccount) => [$subAccount->id => $subAccount->displayName])
        ->all();
@endphp

<x-ui.option-group
    :variant="$variant"
    :options="$paymentOptions"
    :selected="$selected"
    :wire-set="$wireSet"
    {{ $attributes }} />
