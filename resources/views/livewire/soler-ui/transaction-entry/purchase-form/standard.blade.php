<div>
    <x-ui.card variant="purchase" collapsible>
        <x-ui.card-header toggle variant="purchase">
            {{ __('transactions.purchase_form.title') }}
        </x-ui.card-header>

        <div x-show="open" x-cloak class="p-4 space-y-4">
            @php
                $taxOptions = collect(\App\Livewire\SolerUi\TransactionEntry\PurchaseForm\Standard::TAX_OPTIONS)
                    ->mapWithKeys(fn ($option) => [$option => __('transactions.purchase_form.tax_options.'.$option)])
                    ->all();

                $paymentOptions = collect($creditAccounts)
                    ->flatMap(fn ($account) => $account->subAccounts)
                    ->mapWithKeys(fn ($subAccount) => [$subAccount->id => $subAccount->displayName()])
                    ->all();
            @endphp

            @if (session()->has('message'))
                <x-ui.alert variant="success">{{ session('message') }}</x-ui.alert>
            @endif

            @if (session()->has('error'))
                <x-ui.alert variant="danger">{{ session('error') }}</x-ui.alert>
            @endif

            <div class="flex flex-wrap items-end gap-3">
                <x-ui.field
                    class="w-20"
                    :label="__('transactions.purchase_form.fields.date')"
                    :error="$errors->first('date_input')">
                    <input type="text" wire:model.defer="date_input" maxlength="4" size="4"
                        inputmode="numeric" pattern="\d{3,4}" autocomplete="off"
                        placeholder="{{ __('transactions.purchase_form.placeholders.date') }}"
                        class="block w-full px-2 py-2 text-base text-center tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                </x-ui.field>

                <x-ui.field
                    class="flex-1 min-w-[8rem]"
                    :label="__('transactions.purchase_form.fields.amount')"
                    :error="$errors->first('amount')">
                    <input type="text" wire:model.live.debounce.150ms="amount" inputmode="numeric" pattern="\d*"
                        autocomplete="off"
                        class="block w-full px-3 py-2 text-base text-right tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                </x-ui.field>

                @if ($isTaxable)
                    <x-ui.field
                        :label="__('transactions.purchase_form.fields.tax_option')"
                        :error="$errors->first('tax_option')">
                        <x-ui.option-group
                            variant="segmented"
                            :options="$taxOptions"
                            :selected="$tax_option"
                            wire-set="tax_option" />
                    </x-ui.field>
                @endif

                <x-ui.field
                    :label="__('transactions.purchase_form.sections.payment_method')"
                    :error="$errors->first('credit_sub_account_id')">
                    <x-ui.option-group
                        :options="$paymentOptions"
                        :selected="$credit_sub_account_id"
                        wire-set="credit_sub_account_id" />
                </x-ui.field>
            </div>

            <div class="flex flex-wrap gap-3">
                <x-ui.field
                    class="flex-1 min-w-[12rem]"
                    :label="__('transactions.purchase_form.fields.note')"
                    :error="$errors->first('note')">
                    <input type="text" wire:model.defer="note"
                        placeholder="{{ __('transactions.purchase_form.placeholders.note') }}"
                        class="block w-full px-3 py-2 text-sm bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                </x-ui.field>

                <x-ui.field
                    class="flex-1 min-w-[12rem]"
                    :label="__('transactions.purchase_form.fields.counterparty_name')"
                    :error="$errors->first('counterparty_name')">
                    <input type="text" wire:model.defer="counterparty_name"
                        placeholder="{{ __('transactions.purchase_form.placeholders.counterparty_name') }}"
                        class="block w-full px-3 py-2 text-sm bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                </x-ui.field>
            </div>

            <div class="flex justify-end pt-1">
                <x-ui.button variant="secondary" type="button" wire:click="cancel">
                    {{ __('transactions.purchase_form.actions.cancel') }}
                </x-ui.button>
                <x-ui.button variant="confirm" type="button" wire:click="submit"
                    :disabled="$this->amountInputInvalid()" class="block shrink-0 min-w-[11rem]">
                    <span class="{{ $this->amountDisplay() !== '' ? 'font-mono text-base tabular-nums' : '' }}">{{ $this->amountSubmitLabel() }}</span>
                </x-ui.button>
            </div>
        </div>
    </x-ui.card>
</div>
