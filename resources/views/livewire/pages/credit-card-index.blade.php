<div class="py-8">
    <div class="mx-auto max-w-7xl px-4 sm:px-6 lg:px-8">
        <div class="space-y-6">
            <div class="flex flex-col gap-3 lg:flex-row lg:items-end lg:justify-between">
                <div class="space-y-2">
                    <p class="text-sm font-semibold uppercase tracking-[0.2em] text-content-muted">{{ __('navigation.section_other') }}</p>
                    <div class="space-y-2">
                        <h1 class="text-3xl font-semibold tracking-tight text-content">{{ __('credit_cards.title') }}</h1>
                        <p class="max-w-3xl text-sm leading-6 text-content-muted">{{ __('credit_cards.description') }}</p>
                    </div>
                </div>
            </div>

            @if ($cards === [])
                <x-ui.card>
                    <x-ui.card-body class="space-y-4 py-10 text-center">
                        <div class="space-y-2">
                            <h2 class="text-lg font-semibold text-content">{{ __('credit_cards.index.empty_title') }}</h2>
                            <p class="text-sm leading-6 text-content-muted">{{ __('credit_cards.index.empty_description') }}</p>
                        </div>

                        <div>
                            <a href="{{ route('payment-locations.index') }}"
                                class="inline-flex items-center rounded-control bg-action-primary px-4 py-2 text-sm font-semibold text-action-primary-fg shadow-card transition hover:opacity-90">
                                {{ __('credit_cards.index.empty_action') }}
                            </a>
                        </div>
                    </x-ui.card-body>
                </x-ui.card>
            @else
                <div class="grid gap-4">
                    @foreach ($cards as $card)
                        <x-ui.card>
                            <x-ui.card-body class="space-y-4">
                                <div class="flex flex-col gap-3 lg:flex-row lg:items-start lg:justify-between">
                                    <div class="space-y-1">
                                        <a href="{{ $card['detail_url'] }}"
                                            class="text-xl font-semibold tracking-tight text-content underline decoration-transparent transition hover:decoration-current">
                                            {{ $card['name'] }}
                                        </a>
                                        <div class="text-sm text-content-muted">{{ $card['ownership_label'] }}</div>
                                    </div>

                                    <div class="flex flex-col items-start gap-3 lg:items-end">
                                        <a href="{{ $card['detail_url'] }}"
                                            class="inline-flex items-center rounded-control bg-action-primary px-4 py-2 text-sm font-semibold text-action-primary-fg shadow-card transition hover:opacity-90">
                                            {{ __('credit_cards.index.open') }}
                                        </a>
                                    </div>
                                </div>

                                <div class="space-y-2">
                                    <div class="grid grid-cols-4 gap-2 text-xs font-semibold uppercase tracking-[0.16em] text-content-muted sm:grid-cols-6 lg:grid-cols-12">
                                        @foreach ($monthHeaders as $header)
                                            <div class="px-2 text-center">{{ $header }}</div>
                                        @endforeach
                                    </div>

                                    <div class="grid grid-cols-4 gap-2 sm:grid-cols-6 lg:grid-cols-12">
                                        @foreach ($card['month_statuses'] as $month)
                                            <div
                                                @class([
                                                    'rounded-badge border px-2 py-2 text-center text-sm font-semibold',
                                                    'border-status-success-border bg-status-success text-status-success-fg' => $month['is_imported'],
                                                    'border-line bg-surface-muted text-content-muted' => ! $month['is_imported'],
                                                ])>
                                                {{ $month['is_imported'] ? __('credit_cards.index.imported_symbol') : __('credit_cards.index.not_imported_symbol') }}
                                            </div>
                                        @endforeach
                                    </div>
                                </div>
                            </x-ui.card-body>
                        </x-ui.card>
                    @endforeach
                </div>
            @endif
        </div>
    </div>
</div>
