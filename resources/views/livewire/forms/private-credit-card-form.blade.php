@php($isTodoMode = $isTodoMode ?? false)

<div @class([
    'rounded-lg border border-line bg-surface p-6 shadow-card space-y-6' => $isTodoMode,
    'space-y-6' => ! $isTodoMode,
])>
    @if ($isTodoMode)
        <div class="space-y-2">
            @if ($todo?->due_on !== null)
                <div class="text-xs font-semibold uppercase tracking-[0.16em] text-content-muted">
                    {{ __('setup_todos.cash_on_hand.form.due_on', ['date' => $todo->due_on->format('Y-m-d')]) }}
                </div>
            @endif

            <h2 class="text-xl font-semibold tracking-tight text-content">{{ $todo?->title }}</h2>

            <x-todo-body :body="$todo?->body" />
        </div>
    @endif

    @if (! $isTodoMode)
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
    @endif

    <form wire:submit="submit" @class([
        'mt-6 space-y-5' => $isTodoMode,
        'space-y-4' => ! $isTodoMode,
    ])>
        <p class="text-sm leading-6 text-content-muted">
            {{ __('setup_todos.private_credit_card.form.description') }}
        </p>

        <div class="space-y-4">
            @foreach (($inputs['credit_cards'] ?? []) as $index => $creditCard)
                <section
                    wire:key="private-credit-card-{{ $index }}"
                    class="rounded-card border border-line bg-surface-muted p-4"
                >
                    <div class="space-y-5">
                        <div class="grid gap-2">
                            <x-input-label :value="$itemSchema['credit_cards']['item_schema']['issuer_key']['label']" />
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-5">
                                @foreach (($itemSchema['credit_cards']['item_schema']['issuer_key']['options'] ?? []) as $value => $label)
                                    <button
                                        type="button"
                                        wire:click="$set('inputs.credit_cards.{{ $index }}.issuer_key', '{{ $value }}')"
                                        @class([
                                            'rounded-control border px-4 py-3 text-sm font-medium transition text-left justify-start',
                                            'border-transparent bg-action-primary text-action-primary-fg shadow-card' => data_get($inputs, 'credit_cards.'.$index.'.issuer_key') === $value,
                                            'border-line bg-surface text-content hover:bg-surface-muted' => data_get($inputs, 'credit_cards.'.$index.'.issuer_key') !== $value,
                                        ])
                                    >
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.issuer_key')" class="mt-1" />
                        </div>

                        @if (data_get($inputs, 'credit_cards.'.$index.'.issuer_key') === 'other')
                            <div>
                                <x-input-label :value="$itemSchema['credit_cards']['item_schema']['issuer_other']['label']" />
                                <x-ui.input
                                    wire:model="inputs.credit_cards.{{ $index }}.issuer_other"
                                    class="mt-1 block w-full"
                                    :placeholder="__('setup_todos.private_credit_card.form.issuer_other_placeholder')"
                                />
                                <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.issuer_other')" class="mt-2" />
                            </div>
                        @endif

                        <div class="grid gap-2">
                            <x-input-label :value="$itemSchema['credit_cards']['item_schema']['network']['label']" />
                            <div class="grid gap-2 sm:grid-cols-2 xl:grid-cols-4">
                                @foreach (($itemSchema['credit_cards']['item_schema']['network']['options'] ?? []) as $value => $label)
                                    <button
                                        type="button"
                                        wire:click="$set('inputs.credit_cards.{{ $index }}.network', '{{ $value }}')"
                                        @class([
                                            'rounded-control border px-4 py-3 text-sm font-medium transition text-left justify-start',
                                            'border-transparent bg-action-primary text-action-primary-fg shadow-card' => data_get($inputs, 'credit_cards.'.$index.'.network') === $value,
                                            'border-line bg-surface text-content hover:bg-surface-muted' => data_get($inputs, 'credit_cards.'.$index.'.network') !== $value,
                                        ])
                                    >
                                        {{ $label }}
                                    </button>
                                @endforeach
                            </div>
                            <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.network')" class="mt-1" />
                        </div>

                        <div>
                            <x-input-label :value="$itemSchema['credit_cards']['item_schema']['last_four']['label']" />
                            <x-ui.input
                                wire:model="inputs.credit_cards.{{ $index }}.last_four"
                                class="mt-1 block w-full"
                                :placeholder="__('setup_todos.private_credit_card.form.last_four_placeholder')"
                            />
                            <p class="mt-2 text-sm text-content-muted">
                                {{ __('setup_todos.private_credit_card.form.last_four_help') }}
                            </p>
                            <x-input-error :messages="$errors->get('inputs.credit_cards.'.$index.'.last_four')" class="mt-2" />
                        </div>
                    </div>
                </section>
            @endforeach

            <div>
                <x-ui.button-add type="button" wire:click="addItem('credit_cards')">
                    {{ __('setup_todos.private_credit_card.form.add_button') }}
                </x-ui.button-add>
            </div>

            <x-input-error :messages="$errors->get('inputs.credit_cards')" />
        </div>

        <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
            @if ($isTodoMode)
                <x-ui.button-cancel type="button" wire:click="complete" wire:loading.attr="disabled">
                    {{ __('setup_todos.private_credit_card.form.skip_button') }}
                </x-ui.button-cancel>
            @endif

            <x-ui.button-submit wire:loading.attr="disabled">
                {{ __('setup_todos.private_credit_card.form.submit_button') }}
            </x-ui.button-submit>
        </div>

        <p class="text-sm text-content-muted">
            {{ __('setup_todos.private_credit_card.form.footer') }}
        </p>
    </form>

    @if (! $isTodoMode)
        <div class="space-y-3 border-t border-line pt-5">
            <h2 class="text-sm font-semibold text-content">{{ __('payment_locations.registered_title') }}</h2>

            @if ($registeredNames === [])
                <p class="text-sm text-content-muted">{{ __('payment_locations.registered_empty') }}</p>
            @else
                <ul class="grid gap-2 sm:grid-cols-2">
                    @foreach ($registeredNames as $name)
                        <li class="rounded-card border border-line bg-surface-muted px-4 py-3 text-sm text-content">
                            {{ $name }}
                        </li>
                    @endforeach
                </ul>
            @endif
        </div>
    @endif
</div>
