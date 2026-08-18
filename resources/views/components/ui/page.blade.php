@props([
    'title' => null,
    'description' => null,
    'eyebrow' => null,
    'actions' => null,
])

<div {{ $attributes->merge(['class' => 'space-y-6 px-4 py-6 sm:px-6 lg:px-8']) }}>
    @if (isset($eyebrow) || isset($title) || isset($description) || isset($actions))
        <section class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
            @if (isset($eyebrow) || isset($title) || isset($description))
                <div class="min-w-0 space-y-1">
                    @isset($eyebrow)
                        <p class="text-xs font-semibold uppercase tracking-[0.18em] text-content-muted">{{ $eyebrow }}</p>
                    @endisset

                    @isset($title)
                        <h1 class="text-2xl font-semibold tracking-tight text-content">{{ $title }}</h1>
                    @endisset

                    @isset($description)
                        <p class="max-w-4xl text-sm leading-6 text-content-muted">{{ $description }}</p>
                    @endisset
                </div>
            @endif

            @isset($actions)
                <div class="flex w-full flex-col gap-3 lg:w-auto lg:max-w-[40rem] lg:items-end">
                    {{ $actions }}
                </div>
            @endisset
        </section>
    @endif

    {{ $slot }}
</div>
