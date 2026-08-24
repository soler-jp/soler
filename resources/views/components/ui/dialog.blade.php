@props([
    'show' => false,
    'closeAction' => null,
    'maxWidth' => '2xl',
])

@php
    $widthClass = match ($maxWidth) {
        'fit' => 'w-fit max-w-[calc(100vw-2rem)]',
        '7xl' => 'w-full max-w-7xl',
        '6xl' => 'w-full max-w-6xl',
        '5xl' => 'w-full max-w-5xl',
        '4xl' => 'w-full max-w-4xl',
        '3xl' => 'w-full max-w-3xl',
        '2xl' => 'w-full max-w-2xl',
        'xl' => 'w-full max-w-xl',
        default => 'w-full max-w-2xl',
    };
@endphp

@if ($show)
    <div class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0">
        @if ($closeAction)
            <button type="button" wire:click="{{ $closeAction }}" class="fixed inset-0 bg-chrome/50"></button>
        @else
            <div class="fixed inset-0 bg-chrome/50"></div>
        @endif

        <div class="relative mx-auto mb-6 {{ $widthClass }}">
            <div class="overflow-hidden rounded-modal border border-line bg-surface shadow-popover text-content">
                {{ $slot }}
            </div>
        </div>
    </div>
@endif
