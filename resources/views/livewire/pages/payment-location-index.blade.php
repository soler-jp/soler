<div class="py-8">
    <div class="flex w-full flex-col gap-6 px-4 sm:px-6 lg:px-8">
        <div class="space-y-6">
            <div class="space-y-2">
                <p class="text-sm font-semibold uppercase tracking-[0.2em] text-content-muted">Settings</p>
                <div class="space-y-2">
                    <h1 class="text-3xl font-semibold tracking-tight text-content">{{ __('payment_locations.title') }}</h1>
                    <p class="max-w-3xl text-sm leading-6 text-content-muted">
                        {{ __('payment_locations.description') }}
                    </p>
                </div>
            </div>

            <div class="flex flex-wrap items-start gap-6">
                @foreach ($sections as $section)
                    <x-ui.card wire:key="payment-location-section-{{ $section['key'] }}" class="w-[32rem] max-w-full flex-none">
                        <x-ui.card-header>{{ $section['title'] }}</x-ui.card-header>
                        <x-ui.card-body class="space-y-6">
                            @if ($section['form_kind'] === 'livewire_business_bank')
                                <livewire:forms.business-bank-account-form
                                    :business-unit="$selectedBusinessUnit"
                                    :fiscal-year="$selectedFiscalYear"
                                    :key="'payment-location-business-bank'"
                                />
                            @elseif ($section['form_kind'] === 'livewire_cash_on_hand')
                                <livewire:forms.cash-on-hand-form
                                    :business-unit="$selectedBusinessUnit"
                                    :fiscal-year="$selectedFiscalYear"
                                    :key="'payment-location-business-cash'"
                                />
                            @elseif ($section['form_kind'] === 'livewire_business_credit_card')
                                <livewire:forms.business-credit-card-form
                                    :business-unit="$selectedBusinessUnit"
                                    :key="'payment-location-business-credit-card'"
                                />
                            @elseif ($section['form_kind'] === 'livewire_private_bank')
                                <livewire:forms.private-bank-account-form
                                    :business-unit="$selectedBusinessUnit"
                                    :fiscal-year="$selectedFiscalYear"
                                    :key="'payment-location-private-bank'"
                                />
                            @elseif ($section['form_kind'] === 'livewire_private_cash')
                                <livewire:forms.private-cash-form
                                    :business-unit="$selectedBusinessUnit"
                                    :fiscal-year="$selectedFiscalYear"
                                    :key="'payment-location-private-cash'"
                                />
                            @elseif ($section['form_kind'] === 'livewire_private_credit_card')
                                <livewire:forms.private-credit-card-form
                                    :business-unit="$selectedBusinessUnit"
                                    :key="'payment-location-private-credit-card'"
                                />
                            @endif
                        </x-ui.card-body>
                    </x-ui.card>
                @endforeach
            </div>
        </div>
    </div>
</div>
