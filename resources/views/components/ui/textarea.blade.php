@props([
    'rows' => 3,
])

<textarea {{ $attributes->merge([
    'rows' => $rows,
    'class' => 'block w-full rounded-control border border-line bg-surface px-3 py-2 text-sm text-content focus:border-focus focus:bg-surface focus:outline-none focus:ring-2 focus:ring-focus',
]) }}>{{ $slot }}</textarea>
