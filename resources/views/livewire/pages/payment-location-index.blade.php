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

            @if ($noticeMessage)
                <div class="rounded-card border border-status-success-border bg-status-success px-4 py-3 text-sm text-status-success-fg">
                    {{ $noticeMessage }}
                </div>
            @endif

            @if ($errorMessage)
                <div class="rounded-card border border-status-danger-border bg-status-danger px-4 py-3 text-sm text-status-danger-fg">
                    {{ $errorMessage }}
                </div>
            @endif

            <div class="flex flex-wrap items-start gap-6">
                @foreach ($sections as $section)
                    <x-ui.card wire:key="payment-location-section-{{ $section['key'] }}" class="w-[32rem] max-w-full flex-none">
                        <x-ui.card-header>{{ $section['title'] }}</x-ui.card-header>
                        <x-ui.card-body class="space-y-6">
                            @if ($section['form_kind'] === 'livewire_private_bank')
                                <livewire:forms.private-bank-account-form
                                    :business-unit="$selectedBusinessUnit"
                                    :fiscal-year="$selectedFiscalYear"
                                    :key="'payment-location-private-bank'"
                                />
                            @else
                                <p class="text-sm leading-6 text-content-muted">{!! $section['description'] !!}</p>

                                <form wire:submit="submit('{{ $section['key'] }}')" class="space-y-4">
                                    @switch($section['form_kind'])
                                    @case('label_with_balance')
                                        @foreach ((data_get($forms, $section['key'].'.'.$section['input_key']) ?? []) as $index => $item)
                                            <section
                                                wire:key="{{ $section['key'] }}-item-{{ $index }}"
                                                class="rounded-card border border-line bg-surface-muted p-4"
                                            >
                                                <div class="grid gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] md:items-start">
                                                    <div>
                                                        <label class="mb-1 block text-sm font-semibold text-content">
                                                            {{ __($section['translation_prefix'].'.name_label') }}
                                                        </label>
                                                        <x-ui.input
                                                            wire:model="forms.{{ $section['key'] }}.{{ $section['input_key'] }}.{{ $index }}.label"
                                                            :placeholder="__($section['translation_prefix'].'.placeholder')"
                                                        />
                                                        <x-input-error :messages="$errors->get('forms.'.$section['key'].'.'.$section['input_key'].'.'.$index.'.label')" class="mt-2" />
                                                    </div>

                                                    <div>
                                                        <label class="mb-1 block text-sm font-semibold text-content">
                                                            {{ __($section['translation_prefix'].'.opening_balance_label') }}
                                                        </label>
                                                        <x-ui.input
                                                            type="number"
                                                            wire:model="forms.{{ $section['key'] }}.{{ $section['input_key'] }}.{{ $index }}.opening_balance"
                                                            placeholder="0"
                                                        />
                                                        <x-input-error :messages="$errors->get('forms.'.$section['key'].'.'.$section['input_key'].'.'.$index.'.opening_balance')" class="mt-2" />
                                                    </div>

                                                    <div class="md:pt-7">
                                                        <x-ui.button-delete
                                                            type="button"
                                                            wire:click="removeItem('{{ $section['key'] }}', '{{ $section['input_key'] }}', {{ $index }})"
                                                            class="w-full md:w-auto"
                                                        >
                                                            {{ __('payment_locations.remove_item') }}
                                                        </x-ui.button-delete>
                                                    </div>
                                                </div>
                                            </section>
                                        @endforeach
                                        @break

                                    @case('label_only')
                                        @foreach ((data_get($forms, $section['key'].'.'.$section['input_key']) ?? []) as $index => $item)
                                            <section
                                                wire:key="{{ $section['key'] }}-item-{{ $index }}"
                                                class="rounded-card border border-line bg-surface-muted p-4"
                                            >
                                                <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-start">
                                                    <div>
                                                        <label class="mb-1 block text-sm font-semibold text-content">
                                                            {{ __($section['translation_prefix'].'.name_label') }}
                                                        </label>
                                                        <x-ui.input
                                                            wire:model="forms.{{ $section['key'] }}.{{ $section['input_key'] }}.{{ $index }}.label"
                                                            :placeholder="__($section['translation_prefix'].'.placeholder')"
                                                        />
                                                        <x-input-error :messages="$errors->get('forms.'.$section['key'].'.'.$section['input_key'].'.'.$index.'.label')" class="mt-2" />
                                                    </div>

                                                    <div class="md:pt-7">
                                                        <x-ui.button-delete
                                                            type="button"
                                                            wire:click="removeItem('{{ $section['key'] }}', '{{ $section['input_key'] }}', {{ $index }})"
                                                            class="w-full md:w-auto"
                                                        >
                                                            {{ __('payment_locations.remove_item') }}
                                                        </x-ui.button-delete>
                                                    </div>
                                                </div>
                                            </section>
                                        @endforeach
                                        @break

                                    @case('credit_card')
                                        @php($itemSchema = $section['schema']['credit_cards']['item_schema'] ?? [])
                                        @foreach ((data_get($forms, $section['key'].'.credit_cards') ?? []) as $index => $item)
                                            <section
                                                wire:key="{{ $section['key'] }}-item-{{ $index }}"
                                                class="rounded-card border border-line bg-surface-muted p-4"
                                            >
                                                <div class="space-y-5">
                                                    <div class="grid gap-2">
                                                        <label class="block text-sm font-semibold text-content">
                                                            {{ __($section['translation_prefix'].'.issuer_label') }}
                                                        </label>
                                                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                                                            @foreach (($itemSchema['issuer_key']['options'] ?? []) as $value => $label)
                                                                <button
                                                                    type="button"
                                                                    wire:click="$set('forms.{{ $section['key'] }}.credit_cards.{{ $index }}.issuer_key', '{{ $value }}')"
                                                                    @class([
                                                                        'rounded-control border px-4 py-3 text-sm font-medium transition text-left justify-start',
                                                                        'border-transparent bg-action-primary text-action-primary-fg shadow-card' => data_get($forms, $section['key'].'.credit_cards.'.$index.'.issuer_key') === $value,
                                                                        'border-line bg-surface text-content hover:bg-surface-muted' => data_get($forms, $section['key'].'.credit_cards.'.$index.'.issuer_key') !== $value,
                                                                    ])
                                                                >
                                                                    {{ $label }}
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                        <x-input-error :messages="$errors->get('forms.'.$section['key'].'.credit_cards.'.$index.'.issuer_key')" class="mt-1" />
                                                    </div>

                                                    @if (data_get($forms, $section['key'].'.credit_cards.'.$index.'.issuer_key') === 'other')
                                                        <div>
                                                            <label class="mb-1 block text-sm font-semibold text-content">
                                                                {{ __($section['translation_prefix'].'.issuer_other_label') }}
                                                            </label>
                                                            <x-ui.input
                                                                wire:model="forms.{{ $section['key'] }}.credit_cards.{{ $index }}.issuer_other"
                                                                :placeholder="__($section['translation_prefix'].'.issuer_other_placeholder')"
                                                            />
                                                            <x-input-error :messages="$errors->get('forms.'.$section['key'].'.credit_cards.'.$index.'.issuer_other')" class="mt-2" />
                                                        </div>
                                                    @endif

                                                    <div class="grid gap-2">
                                                        <label class="block text-sm font-semibold text-content">
                                                            {{ __($section['translation_prefix'].'.network_label') }}
                                                        </label>
                                                        <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                                            @foreach (($itemSchema['network']['options'] ?? []) as $value => $label)
                                                                <button
                                                                    type="button"
                                                                    wire:click="$set('forms.{{ $section['key'] }}.credit_cards.{{ $index }}.network', '{{ $value }}')"
                                                                    @class([
                                                                        'rounded-control border px-4 py-3 text-sm font-medium transition text-left justify-start',
                                                                        'border-transparent bg-action-primary text-action-primary-fg shadow-card' => data_get($forms, $section['key'].'.credit_cards.'.$index.'.network') === $value,
                                                                        'border-line bg-surface text-content hover:bg-surface-muted' => data_get($forms, $section['key'].'.credit_cards.'.$index.'.network') !== $value,
                                                                    ])
                                                                >
                                                                    {{ $label }}
                                                                </button>
                                                            @endforeach
                                                        </div>
                                                        <x-input-error :messages="$errors->get('forms.'.$section['key'].'.credit_cards.'.$index.'.network')" class="mt-1" />
                                                    </div>

                                                    <div class="grid gap-4 md:grid-cols-[minmax(0,1fr)_auto] md:items-start">
                                                        <div>
                                                            <label class="mb-1 block text-sm font-semibold text-content">
                                                                {{ __($section['translation_prefix'].'.last_four_label') }}
                                                            </label>
                                                            <x-ui.input
                                                                wire:model="forms.{{ $section['key'] }}.credit_cards.{{ $index }}.last_four"
                                                                :placeholder="__($section['translation_prefix'].'.last_four_placeholder')"
                                                            />
                                                            <p class="mt-2 text-sm text-content-muted">
                                                                {{ __($section['translation_prefix'].'.last_four_help') }}
                                                            </p>
                                                            <x-input-error :messages="$errors->get('forms.'.$section['key'].'.credit_cards.'.$index.'.last_four')" class="mt-2" />
                                                        </div>

                                                        <div class="md:pt-7">
                                                            <x-ui.button-delete
                                                                type="button"
                                                                wire:click="removeItem('{{ $section['key'] }}', 'credit_cards', {{ $index }})"
                                                                class="w-full md:w-auto"
                                                            >
                                                                {{ __('payment_locations.remove_item') }}
                                                            </x-ui.button-delete>
                                                        </div>
                                                    </div>
                                                </div>
                                            </section>
                                        @endforeach
                                        @break
                                    @endswitch

                                    <div class="flex flex-wrap items-center justify-between gap-3">
                                        <x-ui.button-add
                                            type="button"
                                            wire:click="addItem('{{ $section['key'] }}', '{{ $section['input_key'] }}')"
                                        >
                                            {{ __($section['translation_prefix'].'.add_button') }}
                                        </x-ui.button-add>

                                        <x-ui.button-submit wire:loading.attr="disabled" wire:target="submit('{{ $section['key'] }}')">
                                            {{ __($section['translation_prefix'].'.submit_button') }}
                                        </x-ui.button-submit>
                                    </div>

                                    <x-input-error :messages="$errors->get('forms.'.$section['key'].'.'.$section['input_key'])" />
                                </form>

                                <div class="space-y-3 border-t border-line pt-5">
                                    <h2 class="text-sm font-semibold text-content">{{ __('payment_locations.registered_title') }}</h2>

                                    @if ($section['registered_names'] === [])
                                        <p class="text-sm text-content-muted">{{ __('payment_locations.registered_empty') }}</p>
                                    @else
                                        <ul class="grid gap-2 sm:grid-cols-2">
                                            @foreach ($section['registered_names'] as $name)
                                                <li class="rounded-card border border-line bg-surface-muted px-4 py-3 text-sm text-content">
                                                    {{ $name }}
                                                </li>
                                            @endforeach
                                        </ul>
                                    @endif
                                </div>
                            @endif
                        </x-ui.card-body>
                    </x-ui.card>
                @endforeach
            </div>
        </div>
    </div>
</div>
