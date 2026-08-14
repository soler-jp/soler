<!DOCTYPE html>
<html lang="{{ str_replace('_', '-', app()->getLocale()) }}" data-theme="default">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">

    <title>{{ __('sandbox.page_title') }}</title>
    <link rel="icon" type="image/svg+xml" href="{{ asset('favicon.svg') }}">
    <link rel="icon" type="image/png" sizes="32x32" href="{{ asset('favicon-32x32.png') }}">
    <link rel="icon" type="image/png" sizes="16x16" href="{{ asset('favicon-16x16.png') }}">
    <link rel="apple-touch-icon" sizes="180x180" href="{{ asset('apple-touch-icon.png') }}">

    <link rel="preconnect" href="https://fonts.bunny.net">
    <link href="https://fonts.bunny.net/css?family=figtree:400,500,600|space-grotesk:500,700&display=swap" rel="stylesheet" />

    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="bg-canvas font-sans antialiased text-content">
    <main class="relative min-h-screen overflow-hidden">
        <div aria-hidden="true" class="pointer-events-none absolute inset-0 -z-10">
            <svg class="absolute inset-0 h-full w-full text-content/[0.045]" xmlns="http://www.w3.org/2000/svg">
                <defs>
                    <pattern id="sandbox-grid" width="56" height="56" patternUnits="userSpaceOnUse">
                        <path d="M56 0H0V56" fill="none" stroke="currentColor" stroke-width="1" />
                    </pattern>
                </defs>
                <rect width="100%" height="100%" fill="url(#sandbox-grid)" />
            </svg>
            <div class="absolute -right-40 top-[-8rem] h-[36rem] w-[36rem] rounded-full bg-brand/20 blur-3xl"></div>
            <div class="absolute inset-x-0 top-0 h-px bg-line"></div>
        </div>

        <div class="relative mx-auto max-w-7xl px-4 py-14 sm:px-6 lg:px-8 lg:py-20">
            <header>
                <h1 class="font-['Space_Grotesk'] text-5xl font-bold leading-[1.05] tracking-tight text-content sm:text-6xl lg:text-7xl">
                    {{ __('sandbox.headline') }}
                </h1>

                <p class="mt-6 text-lg leading-8 text-content-muted">
                    {{ __('sandbox.subheadline') }}
                </p>

                <dl class="mt-8 flex flex-wrap items-center gap-x-8 gap-y-3 text-sm text-content-muted">
                    <div class="flex items-center gap-2">
                        <span class="relative flex h-2 w-2">
                            <span class="absolute inline-flex h-full w-full animate-ping rounded-full {{ $sandboxCanIssue ? 'bg-status-success-fg' : 'bg-status-warning-fg' }} opacity-60"></span>
                            <span class="relative inline-flex h-2 w-2 rounded-full {{ $sandboxCanIssue ? 'bg-status-success-fg' : 'bg-status-warning-fg' }}"></span>
                        </span>
                        <dt class="sr-only">{{ __('sandbox.availability_heading') }}</dt>
                        <dd class="font-medium text-content">
                            {{ $sandboxCanIssue ? __('sandbox.availability_open') : __('sandbox.availability_closed') }}
                        </dd>
                    </div>
                    <div class="hidden h-4 w-px bg-line sm:block"></div>
                    <div class="flex items-center gap-2">
                        <dt class="sr-only">{{ __('sandbox.limits') }}</dt>
                        <dd>{{ __('sandbox.limits') }}</dd>
                    </div>
                </dl>
            </header>

            <div class="mt-14 grid gap-8 lg:grid-cols-[minmax(0,1.55fr)_minmax(20rem,0.75fr)]">
                <section class="space-y-6">
                    @if ($errors->has('sandbox'))
                        <x-ui.alert variant="danger">
                            {{ $errors->first('sandbox') }}
                        </x-ui.alert>
                    @endif

                    @if (! $sandboxCanIssue && filled($sandboxIssueBlockedReason))
                        <x-ui.alert variant="warning">
                            {{ $sandboxIssueBlockedReason }}
                        </x-ui.alert>
                    @endif

                    <div class="grid gap-6 @if (count($seedOptions) > 1) md:grid-cols-2 @endif">
                        @foreach ($seedOptions as $seedOption)
                            <article class="group relative flex flex-col overflow-hidden rounded-card border border-line bg-surface p-7 shadow-card transition duration-200 hover:-translate-y-1 hover:shadow-popover">
                                <span aria-hidden="true" class="absolute inset-x-0 top-0 h-1 origin-left scale-x-0 bg-brand transition-transform duration-300 group-hover:scale-x-100"></span>

                                <span aria-hidden="true" class="pointer-events-none absolute -right-2 -top-4 font-['Space_Grotesk'] text-[7rem] font-bold leading-none text-brand/10 select-none">
                                    {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}
                                </span>

                                <div class="relative flex items-center gap-2">
                                    <span class="inline-flex items-center rounded-badge border border-line bg-surface-muted px-2.5 py-0.5 text-[0.65rem] font-semibold uppercase tracking-[0.2em] text-content-muted">
                                        {{ __('sandbox.card_number_label') }} · {{ str_pad((string) $loop->iteration, 2, '0', STR_PAD_LEFT) }}
                                    </span>
                                </div>

                                <h2 class="relative mt-5 font-['Space_Grotesk'] text-3xl font-bold tracking-tight text-content">
                                    {{ $seedOption['name'] }}
                                </h2>

                                <p class="relative mt-3 text-sm leading-7 text-content-muted">
                                    {{ $seedOption['description'] }}
                                </p>

                                <div class="relative mt-6 border-t border-line pt-5">
                                    <p class="text-xs font-semibold uppercase tracking-[0.18em] text-content-muted">
                                        {{ __('sandbox.card_points_title') }}
                                    </p>
                                    <ul class="mt-3 space-y-2 text-sm leading-6 text-content">
                                        @foreach ([__('sandbox.card_point_1'), __('sandbox.card_point_2'), __('sandbox.card_point_3')] as $point)
                                            <li class="flex items-start gap-2.5">
                                                <span aria-hidden="true" class="mt-2 inline-block h-1.5 w-1.5 flex-none rounded-full bg-brand"></span>
                                                <span>{{ $point }}</span>
                                            </li>
                                        @endforeach
                                    </ul>
                                </div>

                                <form method="POST" action="{{ route('sandbox.issue') }}" class="relative mt-7 flex-1 flex flex-col justify-end">
                                    @csrf
                                    <input type="hidden" name="seed_type" value="{{ $seedOption['key'] }}">

                                    <x-ui.button
                                        type="submit"
                                        icon="arrow-right"
                                        iconPosition="right"
                                        class="w-full py-3 text-base"
                                        :disabled="! $sandboxCanIssue"
                                    >
                                        {{ $sandboxCanIssue ? __('sandbox.cta') : __('sandbox.cta_disabled') }}
                                    </x-ui.button>

                                    @if ($sandboxCanIssue)
                                        <p class="mt-3 text-center text-xs text-content-muted">
                                            {{ __('sandbox.card_cta_hint') }}
                                        </p>
                                    @endif
                                </form>
                            </article>
                        @endforeach
                    </div>

                    <div class="flex gap-3 rounded-control border-l-4 border-status-warning-border bg-status-warning px-4 py-3 text-status-warning-fg">
                        <svg class="mt-0.5 h-5 w-5 flex-none" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v3.75m-9.303 3.376c-.866 1.5.217 3.374 1.948 3.374h14.71c1.732 0 2.813-1.874 1.948-3.374L13.949 3.378c-.866-1.5-3.032-1.5-3.898 0L2.697 16.126zM12 15.75h.008v.008H12v-.008z" />
                        </svg>
                        <div class="text-sm leading-6">
                            <p class="font-semibold">{{ __('sandbox.notice.line_1') }}</p>
                            <p class="mt-1 text-status-warning-fg/85">{{ __('sandbox.notice.line_2') }} {{ __('sandbox.notice.line_3') }}</p>
                        </div>
                    </div>
                </section>

                <aside class="space-y-6">
                    <div class="rounded-card border border-line bg-surface p-6 shadow-card">
                        <p class="text-xs font-semibold uppercase tracking-[0.2em] text-brand">{{ __('sandbox.steps.title') }}</p>
                        <ol class="mt-5 space-y-5">
                            @foreach (__('sandbox.steps.items') as $index => $step)
                                <li class="relative flex gap-4">
                                    @if (! $loop->last)
                                        <span aria-hidden="true" class="absolute left-[15px] top-9 bottom-[-1.25rem] w-px bg-line"></span>
                                    @endif
                                    <span class="relative z-10 flex h-8 w-8 flex-none items-center justify-center rounded-badge border border-line bg-surface font-['Space_Grotesk'] text-sm font-bold text-brand">
                                        {{ $index + 1 }}
                                    </span>
                                    <div class="min-w-0 pt-1">
                                        <p class="text-sm font-semibold text-content">{{ $step['title'] }}</p>
                                        <p class="mt-1 text-sm leading-6 text-content-muted">{{ $step['body'] }}</p>
                                    </div>
                                </li>
                            @endforeach
                        </ol>
                    </div>

                </aside>
            </div>
        </div>
    </main>
</body>

</html>
