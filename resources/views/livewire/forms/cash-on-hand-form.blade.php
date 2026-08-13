@php($isTodoMode = $isTodoMode ?? false)

<div @class([
    'rounded-card border border-line bg-surface p-6 shadow-card' => $isTodoMode,
    'space-y-6' => ! $isTodoMode,
])>
    @if ($isTodoMode)
        <div class="space-y-2">
            @if ($todo?->due_on !== null)
                <div class="text-sm font-semibold uppercase tracking-[0.16em] text-content-muted">
                    {{ __('setup_todos.cash_on_hand.form.due_on', ['date' => $todo->due_on->format('Y-m-d')]) }}
                </div>
            @endif

            <h2 class="text-xl font-semibold tracking-tight text-content">{{ $todo->title }}</h2>

            <x-todo-body :body="$todo->body" />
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
            {!! __('setup_todos.cash_on_hand.form.description') !!}
        </p>

        <div class="space-y-4">
            @foreach (($inputs['cash_accounts'] ?? []) as $index => $cashAccount)
                <section
                    wire:key="cash-on-hand-{{ $index }}"
                    class="rounded-card border border-line bg-surface-muted p-4"
                >
                    <div class="grid gap-4 md:grid-cols-[minmax(0,2fr)_minmax(0,1fr)_auto] md:items-start">
                        <div>
                            <x-input-label :value="__('setup_todos.cash_on_hand.form.name_label')" />
                            <x-ui.input
                                wire:model="inputs.cash_accounts.{{ $index }}.label"
                                class="mt-1 block w-full"
                                :placeholder="__('setup_todos.cash_on_hand.form.placeholder')"
                            />
                            <x-input-error :messages="$errors->get('inputs.cash_accounts.'.$index.'.label')" class="mt-2" />
                        </div>

                        <div>
                            <x-input-label :value="__('setup_todos.cash_on_hand.form.opening_balance_label')" />
                            <x-ui.input
                                type="number"
                                wire:model="inputs.cash_accounts.{{ $index }}.opening_balance"
                                class="mt-1 block w-full"
                                placeholder="0"
                            />
                            <x-input-error :messages="$errors->get('inputs.cash_accounts.'.$index.'.opening_balance')" class="mt-2" />
                        </div>

                        <div class="md:pt-7">
                            <x-ui.button-delete
                                type="button"
                                wire:click="removeItem('cash_accounts', {{ $index }})"
                                class="w-full md:w-auto"
                            />
                        </div>
                    </div>
                </section>
            @endforeach

            <div class="flex flex-wrap items-center justify-between gap-3">
                <x-ui.button-add type="button" wire:click="addItem('cash_accounts')">
                    {{ __('setup_todos.cash_on_hand.form.add_button') }}
                </x-ui.button-add>

                @if (! $isTodoMode)
                    <x-ui.button-submit wire:loading.attr="disabled">
                        {{ __('setup_todos.cash_on_hand.form.submit_button') }}
                    </x-ui.button-submit>
                @endif
            </div>

            <x-input-error :messages="$errors->get('inputs.cash_accounts')" />
        </div>

        @if ($isTodoMode)
            <div class="flex flex-wrap items-center justify-end gap-3 pt-2">
                <x-ui.button-cancel type="button" wire:click="complete" wire:loading.attr="disabled">
                    {{ __('setup_todos.cash_on_hand.form.skip_button') }}
                </x-ui.button-cancel>

                <x-ui.button-submit wire:loading.attr="disabled">
                    {{ __('setup_todos.cash_on_hand.form.submit_button') }}
                </x-ui.button-submit>
            </div>

            <p class="text-sm text-content-muted">
                {{ __('setup_todos.cash_on_hand.form.footer') }}
            </p>
        @endif
    </form>

    @if (! $isTodoMode)
        <div class="space-y-3 border-t border-line pt-5">
            <h2 class="text-sm font-semibold text-content">{{ __('payment_locations.registered_title') }}</h2>

            @if ($registeredNames->isEmpty())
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
