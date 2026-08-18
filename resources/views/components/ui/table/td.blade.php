@props([
    'align' => 'left',
])

@php
    $alignmentClass = match ($align) {
        'center' => 'text-center',
        'right' => 'text-right',
        default => 'text-left',
    };
@endphp

<td {{ $attributes->merge(['class' => 'border-b border-line px-4 py-4 align-middle text-content '.$alignmentClass]) }}>
    {{ $slot }}
</td>
