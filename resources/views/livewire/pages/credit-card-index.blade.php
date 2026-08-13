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
                <div class="space-y-0">
                    <div class="overflow-x-auto">
                        <x-ui.tab-list variant="connected">
                            @foreach ($cards as $card)
                                <x-ui.tab
                                    variant="connected"
                                    wire:click="selectCreditCard({{ $card['id'] }})"
                                    :active="$selectedCreditCard?->id === $card['id']"
                                >
                                    {{ $card['name'] }}
                                </x-ui.tab>
                            @endforeach
                        </x-ui.tab-list>
                    </div>

                    <div class="rounded-b-card border-x border-b border-line bg-surface p-4">
                        @if ($selectedCreditCard !== null)
                            <livewire:pages.credit-card-show :credit-card="$selectedCreditCard" :key="'credit-card-show-'.$selectedCreditCard->id" />
                        @endif
                    </div>
                </div>
            @endif
        </div>
    </div>
</div>
