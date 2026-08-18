@php
    $counterpartyOptions = $counterparties
        ->mapWithKeys(fn ($counterparty) => [$counterparty->id => $counterparty->name])
        ->all();

    $intervalOptions = collect(__('recurring_income_form.options.interval'))->all();

    $receiptOptions = collect($receiptStandardSubAccounts)
        ->merge($receiptOwnerDrawSubAccounts)
        ->mapWithKeys(fn ($subAccount) => [$subAccount->id => $subAccount->displayName()])
        ->all();

    $taxOptions = collect(__('recurring_income_form.options.tax_option'))->all();

    $isTaxable = auth()->user()->selectedBusinessUnitOrFail()->currentFiscalYear?->is_taxable;
@endphp

<div>
    <x-ui.card>
        <x-ui.card-header>
            {{ __('recurring_income_form.title') }}
        </x-ui.card-header>

        <div class="space-y-4 px-4 py-4">
            @if (session()->has('message'))
                <p class="rounded-card border border-status-success-border bg-status-success px-4 py-3 text-sm text-status-success-fg">
                    {{ session('message') }}
                </p>
            @endif

            @if (! $confirming)
                <form wire:submit="submit" class="space-y-4">
                    <div class="space-y-4">
                        <div class="grid gap-2 md:grid-cols-[9rem_minmax(0,1fr)] md:items-start">
                            <label class="text-sm font-semibold text-content md:pt-2">
                                {{ __('recurring_income_form.fields.name') }}
                            </label>
                            <div>
                                <x-ui.input wire:model="form.name" :placeholder="__('recurring_income_form.placeholders.name')" />
                                @error('form.name')
                                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="grid gap-2 md:grid-cols-[9rem_minmax(0,1fr)] md:items-start">
                            <label class="text-sm font-semibold text-content md:pt-2">
                                {{ __('recurring_income_form.fields.counterparty_id') }}
                            </label>
                            <div>
                                <x-ui.option-group
                                    :options="$counterpartyOptions"
                                    :selected="$form['counterparty_id']"
                                    wire-set="form.counterparty_id" />
                                <p class="mt-1 text-xs text-content-muted">
                                    {{ __('recurring_income_form.help.counterparty_id') }}
                                </p>
                                @error('form.counterparty_id')
                                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="grid gap-2 md:grid-cols-[9rem_minmax(0,1fr)] md:items-start">
                            <label class="text-sm font-semibold text-content md:pt-2">
                                {{ __('recurring_income_form.fields.interval') }}
                            </label>
                            <div class="space-y-3">
                                <div class="flex flex-wrap items-start gap-3">
                                    <x-ui.option-group
                                        variant="segmented"
                                        :options="$intervalOptions"
                                        :selected="$form['interval']"
                                        wire-set="form.interval" />

                                    @if ($form['interval'] === 'yearly')
                                        <div class="flex flex-wrap items-start gap-3">
                                            <div class="inline-flex items-center gap-2 shrink-0">
                                                <label class="text-sm font-semibold text-content whitespace-nowrap">
                                                    {{ __('recurring_income_form.fields.month_of_year') }}
                                                </label>
                                                <x-ui.input
                                                    class="w-[4.5rem]"
                                                    type="text"
                                                    inputmode="numeric"
                                                    pattern="\d*"
                                                    maxlength="2"
                                                    wire:model.live="form.month_of_year" />
                                                @error('form.month_of_year')
                                                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                                @enderror
                                            </div>

                                            <div class="inline-flex items-center gap-2 shrink-0">
                                                <label class="text-sm font-semibold text-content whitespace-nowrap">
                                                    {{ __('recurring_income_form.fields.day_of_month') }}
                                                </label>
                                                <x-ui.input
                                                    class="w-[4.5rem]"
                                                    type="text"
                                                    inputmode="numeric"
                                                    pattern="\d*"
                                                    maxlength="2"
                                                    wire:model.live="form.day_of_month" />
                                                @error('form.day_of_month')
                                                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        </div>
                                    @endif
                                </div>

                                @error('form.interval')
                                    <p class="text-xs text-status-danger-fg">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>

                        <div class="grid gap-2 md:grid-cols-[9rem_minmax(0,1fr)] md:items-start">
                            <label class="text-sm font-semibold text-content md:pt-2">
                                {{ __('recurring_income_form.fields.amount_withholding') }}
                            </label>
                            <div class="space-y-2">
                                <div class="flex flex-wrap items-start gap-3">
                                <div class="w-full max-w-[12rem]">
                                    <x-ui.input type="text" inputmode="numeric" pattern="\d*" wire:model.live="form.gross_amount" />
                                    @error('form.gross_amount')
                                        <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                    @enderror
                                </div>

                                @if ($isTaxable)
                                    <div>
                                        <x-ui.option-group
                                            variant="segmented"
                                            :options="$taxOptions"
                                            :selected="$form['tax_option']"
                                            wire-set="form.tax_option" />
                                        @error('form.tax_option')
                                            <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                        @enderror
                                    </div>
                                @endif

                                <div class="flex flex-wrap items-start gap-3">
                                    <label class="inline-flex min-h-[42px] items-center gap-2 text-sm font-semibold text-content">
                                        <input type="checkbox" wire:model.live="form.is_withholding" class="rounded border-line text-action-primary focus:ring-focus">
                                        {{ __('recurring_income_form.fields.is_withholding') }}
                                    </label>

                                    @if ($form['is_withholding'])
                                        <div class="inline-flex items-center gap-2">
                                            <label class="text-sm font-semibold text-content whitespace-nowrap">
                                                {{ __('recurring_income_form.fields.withholding_tax_amount') }}
                                            </label>
                                            <div class="w-[12rem]">
                                                <x-ui.input type="text" inputmode="numeric" pattern="\d*" wire:model.live="form.withholding_tax_amount" />
                                                @error('form.withholding_tax_amount')
                                                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                                @enderror
                                            </div>
                                        </div>
                                    @endif
                                </div>
                                </div>

                                <p class="text-xs text-content-muted">
                                    {{ __('recurring_income_form.help.amount_withholding') }}
                                </p>
                            </div>
                        </div>

                        <div class="grid gap-2 md:grid-cols-[9rem_minmax(0,1fr)] md:items-start">
                            <label class="text-sm font-semibold text-content md:pt-2">
                                {{ __('recurring_income_form.fields.debit_sub_account_id') }}
                            </label>
                            <div>
                                <x-ui.option-group
                                    :options="$receiptOptions"
                                    :selected="$form['debit_sub_account_id']"
                                    wire-set="form.debit_sub_account_id" />
                                @error('form.debit_sub_account_id')
                                    <p class="mt-1 text-xs text-status-danger-fg">{{ $message }}</p>
                                @enderror
                            </div>
                        </div>
                    </div>

                    <div class="flex justify-end">
                        <x-ui.button type="submit" variant="confirm">
                            {{ __('recurring_income_form.actions.review') }}
                        </x-ui.button>
                    </div>
                </form>
            @else
                <div class="space-y-4">
                    <div class="text-sm font-semibold text-content">
                        {{ __('recurring_income_form.confirm.title') }}
                    </div>

                    <dl class="grid w-fit min-w-[24rem] gap-x-8 gap-y-2 text-sm sm:grid-cols-[max-content_max-content]">
                        <div class="contents">
                            <dt class="text-content-muted">{{ __('recurring_income_form.fields.name') }}</dt>
                            <dd class="text-content">{{ $form['name'] }}</dd>
                        </div>
                        <div class="contents">
                            <dt class="text-content-muted">{{ __('recurring_income_form.fields.counterparty_id') }}</dt>
                            <dd class="text-content">{{ $this->selectedCounterpartyLabel() }}</dd>
                        </div>
                        <div class="contents">
                            <dt class="text-content-muted">{{ __('recurring_income_form.fields.interval') }}</dt>
                            <dd class="text-content">{{ $this->selectedScheduleLabel() }}</dd>
                        </div>
                        <div class="contents">
                            <dt class="text-content-muted">{{ __('recurring_income_form.fields.gross_amount') }}</dt>
                            <dd class="text-content tabular-nums">{{ $this->grossAmountDisplay() }}</dd>
                        </div>
                        @if ($isTaxable)
                            <div class="contents">
                                <dt class="text-content-muted">{{ __('recurring_income_form.fields.tax_option') }}</dt>
                                <dd class="text-content">{{ __('recurring_income_form.options.tax_option.' . $form['tax_option']) }}</dd>
                            </div>
                        @endif
                        @if ($form['is_withholding'])
                            <div class="contents">
                                <dt class="text-content-muted">{{ __('recurring_income_form.fields.withholding_tax_amount') }}</dt>
                                <dd class="text-content tabular-nums">{{ $this->withholdingAmountDisplay() }}</dd>
                            </div>
                        @endif
                        <div class="contents">
                            <dt class="text-content-muted">{{ __('recurring_income_form.fields.debit_sub_account_id') }}</dt>
                            <dd class="text-content">{{ $this->selectedReceiptLabel() }}</dd>
                        </div>
                    </dl>

                    <div class="flex flex-wrap items-center gap-2 pt-1">
                        <x-ui.button type="button" variant="secondary" wire:click="back">
                            {{ __('recurring_income_form.actions.back') }}
                        </x-ui.button>
                        <x-ui.button type="button" variant="confirm" wire:click="save">
                            {{ __('recurring_income_form.actions.submit') }}
                        </x-ui.button>
                    </div>
                </div>
            @endif
        </div>
    </x-ui.card>
</div>
