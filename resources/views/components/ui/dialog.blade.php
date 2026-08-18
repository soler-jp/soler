@props([
    'show' => false,
    'closeAction' => null,
    'maxWidth' => '2xl',
])

@php
    $maxWidthClass = match ($maxWidth) {
        '4xl' => 'max-w-4xl',
        '3xl' => 'max-w-3xl',
        '2xl' => 'max-w-2xl',
        'xl' => 'max-w-xl',
        default => 'max-w-2xl',
    };
@endphp

@if ($show)
    <div class="fixed inset-0 z-50 overflow-y-auto px-4 py-6 sm:px-0">
        @if ($closeAction)
            <button type="button" wire:click="{{ $closeAction }}" class="fixed inset-0 bg-chrome/50"></button>
        @else
            <div class="fixed inset-0 bg-chrome/50"></div>
        @endif

        <div class="relative mx-auto mb-6 w-full {{ $maxWidthClass }}">
            <div class="overflow-hidden rounded-modal border border-line bg-surface shadow-popover text-content">
                {{ $slot }}
            </div>
        </div>
    </div>
@endif
