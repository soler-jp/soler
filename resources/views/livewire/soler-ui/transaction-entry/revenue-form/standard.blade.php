<div>
    <x-ui.card variant="revenue" collapsible>
        <x-ui.card-header toggle variant="revenue">
            {{ __('transactions.revenue_form.title') }}
        </x-ui.card-header>

        <div x-show="open" x-cloak class="p-4 space-y-4">
            @php
                $taxOptions = collect(\App\Livewire\SolerUi\TransactionEntry\RevenueForm\Standard::TAX_OPTIONS)
                    ->mapWithKeys(fn ($option) => [$option => __('transactions.revenue_form.tax_options.'.$option)])
                    ->all();

                $receiptOptions = collect($receiptStandardSubAccounts)
                    ->merge($receiptOwnerDrawSubAccounts)
                    ->merge($receiptSpecialSubAccounts)
                    ->mapWithKeys(fn ($subAccount) => [$subAccount->id => $subAccount->displayName()])
                    ->all();
            @endphp

            @if (! $confirming)
                @if (session()->has('message'))
                    <x-ui.alert variant="success">{{ session('message') }}</x-ui.alert>
                @endif

                @if (session()->has('error'))
                    <x-ui.alert variant="danger">{{ session('error') }}</x-ui.alert>
                @endif

                {{-- 日付 / 金額 / 消費税 --}}
                <div class="flex flex-wrap items-end gap-3">
                    <x-ui.field
                        class="w-20"
                        :label="__('transactions.revenue_form.fields.date')"
                        :error="$errors->first('date_input')">
                        <input type="text" wire:model.defer="date_input" maxlength="4" size="4"
                            inputmode="numeric" pattern="\d{3,4}" autocomplete="off"
                            placeholder="{{ __('transactions.revenue_form.placeholders.date') }}"
                            class="block w-full px-2 py-2 text-base text-center tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                    </x-ui.field>

                    <x-ui.field
                        class="flex-1 min-w-[8rem]"
                        :label="__('transactions.revenue_form.fields.amount')"
                        :error="$errors->first('amount')">
                        <input type="text" wire:model.live.debounce.150ms="amount" inputmode="numeric" pattern="\d*"
                            autocomplete="off"
                            class="block w-full px-3 py-2 text-base text-right tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                    </x-ui.field>

                    @if ($isTaxable)
                        <x-ui.field
                            :label="__('transactions.revenue_form.fields.tax_option')"
                            :error="$errors->first('tax_option')">
                            <x-ui.option-group
                                variant="segmented"
                                :options="$taxOptions"
                                :selected="$tax_option"
                                wire-set="tax_option" />
                        </x-ui.field>
                    @endif

                    <x-ui.field
                        :label="__('transactions.revenue_form.sections.receipt_method')"
                        :error="$errors->first('receipt_sub_account_id')">
                        <x-ui.option-group
                            :options="$receiptOptions"
                            :selected="$receipt_sub_account_id"
                            wire-set="receipt_sub_account_id" />
                    </x-ui.field>
                </div>

                {{-- 何の売上か / 取引先 --}}
                <div class="flex flex-wrap gap-3">
                    <x-ui.field
                        class="flex-1 min-w-[12rem]"
                        :label="__('transactions.revenue_form.fields.note')"
                        :error="$errors->first('note')">
                        <input type="text" wire:model.defer="note"
                            placeholder="{{ __('transactions.revenue_form.placeholders.note') }}"
                            class="block w-full px-3 py-2 text-sm bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                    </x-ui.field>

                    <x-ui.field
                        class="flex-1 min-w-[12rem]"
                        :label="__('transactions.revenue_form.fields.counterparty_name')"
                        :error="$errors->first('counterparty_name')">
                        <input type="text" wire:model.defer="counterparty_name"
                            placeholder="{{ __('transactions.revenue_form.placeholders.counterparty_name') }}"
                            class="block w-full px-3 py-2 text-sm bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                    </x-ui.field>
                </div>

                {{-- 源泉徴収 --}}
                <div class="space-y-2" x-data>
                    <label class="inline-flex items-center gap-2 text-sm font-semibold text-content">
                        <input type="checkbox" wire:model.live="withholding"
                            class="rounded border-line text-action-primary focus:ring-focus">
                        {{ __('transactions.revenue_form.fields.withholding') }}
                    </label>

                    <div x-show="$wire.withholding" x-cloak>
                        <x-ui.field
                            class="w-40"
                            :label="__('transactions.revenue_form.fields.withholding_amount')"
                            :error="$errors->first('withholding_amount')">
                            <input type="text" wire:model.defer="withholding_amount" inputmode="numeric" pattern="\d*"
                                autocomplete="off"
                                class="block w-full px-3 py-2 text-base text-right tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
                        </x-ui.field>
                    </div>
                </div>

                <div class="flex justify-end pt-1">
                    <x-ui.button variant="confirm" type="button" wire:click="submit"
                        :disabled="$this->amountInputInvalid()" class="block shrink-0 min-w-[11rem]">
                        <span class="{{ $this->amountDisplay() !== '' ? 'font-mono text-base tabular-nums' : '' }}">{{ $this->amountSubmitLabel() }}</span>
                    </x-ui.button>
                </div>
            @else
                {{-- 源泉徴収あり: 確認画面 --}}
                <div class="space-y-4">
                    <div class="text-sm font-semibold text-content">
                        {{ __('transactions.revenue_form.confirm.title') }}
                    </div>

                    <dl class="space-y-1 text-sm">
                        <div class="flex justify-between gap-4">
                            <dt class="text-content-muted">
                                @if ($this->confirmTaxRate > 0)
                                    {{ __('transactions.revenue_form.confirm.amount_net_taxable') }}
                                @else
                                    {{ __('transactions.revenue_form.confirm.amount_net_exempt') }}
                                @endif
                            </dt>
                            <dd class="tabular-nums text-content">
                                {{ number_format($this->confirmNetAmount) }} 円
                            </dd>
                        </div>

                        @if ($this->confirmTaxRate === 10)
                            <div class="flex justify-between gap-4">
                                <dt class="text-content-muted">
                                    {{ __('transactions.revenue_form.confirm.tax_10') }}
                                </dt>
                                <dd class="tabular-nums text-content">
                                    {{ number_format($this->confirmTaxAmount) }} 円
                                </dd>
                            </div>
                        @elseif ($this->confirmTaxRate === 8)
                            <div class="flex justify-between gap-4">
                                <dt class="text-content-muted">
                                    {{ __('transactions.revenue_form.confirm.tax_8') }}
                                </dt>
                                <dd class="tabular-nums text-content">
                                    {{ number_format($this->confirmTaxAmount) }} 円
                                </dd>
                            </div>
                        @endif

                        <div class="flex justify-between gap-4">
                            <dt class="text-content-muted">
                                {{ __('transactions.revenue_form.confirm.withholding') }}
                            </dt>
                            <dd class="tabular-nums text-content">
                                {{ number_format($this->confirmWithholdingAmount) }} 円
                            </dd>
                        </div>
                    </dl>

                    <div class="text-sm text-content-muted">
                        {{ __('transactions.revenue_form.confirm.connector') }}
                    </div>

                    <div class="text-base text-content">
                        {{ $this->confirmSettlementMessage }}
                    </div>

                    <div class="flex gap-2 pt-1">
                        <x-ui.button variant="secondary" type="button" wire:click="back" class="flex-1">
                            {{ __('transactions.revenue_form.actions.back') }}
                        </x-ui.button>
                        <x-ui.button variant="confirm" type="button" wire:click="confirm" class="flex-1">
                            {{ __('transactions.revenue_form.actions.confirm') }}
                        </x-ui.button>
                    </div>
                </div>
            @endif
        </div>
    </x-ui.card>
</div>
