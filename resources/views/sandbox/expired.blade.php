<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="default">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ __('sandbox.expired.title') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">
    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600&display=swap" rel="stylesheet" />
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-canvas font-sans antialiased text-content">
    <main class="relative min-h-screen overflow-hidden">
        <div class="absolute inset-x-0 top-0 h-72 bg-action-primary/10 blur-3xl"></div>
        <div class="absolute right-0 top-24 h-64 w-64 rounded-full bg-status-info/60 blur-3xl"></div>

        <div class="relative mx-auto flex min-h-screen max-w-3xl items-center px-4 py-16 sm:px-6 lg:px-8">
            <div class="w-full rounded-card border border-line bg-surface p-8 shadow-card sm:p-10">
                <p class="text-sm font-semibold uppercase tracking-[0.18em] text-brand">{{ __('sandbox.expired.eyebrow') }}</p>
                <h1 class="mt-4 text-3xl font-semibold tracking-tight text-content sm:text-4xl">{{ __('sandbox.expired.title') }}</h1>

                <div class="mt-6 space-y-3 text-base leading-7 text-content-muted">
                    <p>{{ __('sandbox.expired.session_finished') }}</p>
                    <p>{{ __('sandbox.expired.data_notice') }}</p>
                    <div class="rounded-card border border-status-danger-border bg-status-danger px-5 py-4 text-sm leading-7 text-status-danger-fg shadow-card">
                        <p>{{ __('sandbox.notice.line_1') }}</p>
                        <p>{{ __('sandbox.notice.line_2') }}</p>
                        <p>{{ __('sandbox.notice.line_3') }}</p>
                    </div>
                </div>

                <div class="mt-8 flex flex-col gap-3 sm:flex-row">
                    <a href="{{ route('sandbox.index') }}"
                        class="inline-flex items-center justify-center rounded-control border border-line bg-surface-muted px-5 py-3 text-sm font-semibold text-content transition hover:bg-surface">
                        {{ __('sandbox.expired.back_to_top') }}
                    </a>
                </div>
            </div>
        </div>
    </main>
</body>

</html>
