@php
    $dataTheme = auth()->user()?->selectedBusinessUnit?->isViewingPastFiscalYear()
        ? 'stone'
        : 'default';
@endphp
<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="{{ $dataTheme }}">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">

    <title>{{ config('app.name', 'Laravel') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">

    <!-- Fonts -->
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />

    <!-- Scripts -->
    @vite(['resources/css/app.css', 'resources/js/app.js'])
    @livewireStyles
</head>

<body class="font-sans antialiased">
    <div class="min-h-screen bg-canvas lg:flex">
        @include('layouts.navigation')

        <div class="flex min-h-screen min-w-0 flex-1 flex-col">
            @include('layouts.partials.sandbox-banner')

            @isset($header)
                <header class="border-b border-stone-300 bg-white">
                    <div class="mx-auto w-full max-w-7xl px-4 py-4 sm:px-6 lg:px-8">
                        {{ $header }}
                    </div>
                </header>
            @endisset

            <livewire:layout.fiscal-year-switcher />

            <main class="flex-1">
                {{ $slot }}
            </main>
        </div>
    </div>
    @livewireScripts
</body>

</html>
