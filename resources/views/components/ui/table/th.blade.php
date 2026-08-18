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

<th {{ $attributes->merge(['class' => 'border-b border-line px-4 py-3 font-semibold text-content-muted '.$alignmentClass]) }}>
    {{ $slot }}
</th>
