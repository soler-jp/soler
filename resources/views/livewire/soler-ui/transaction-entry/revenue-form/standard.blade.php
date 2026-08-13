<div>
    <x-ui.card variant="revenue" collapsible>
        <x-ui.card-header toggle variant="revenue">
            {{ __('transactions.revenue_form.title') }}
        </x-ui.card-header>

        <div x-show="open" x-cloak class="p-4 space-y-4">
            @if (! $confirming)
                @include('livewire.soler-ui.transaction-entry.revenue-form.partials.form-body')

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
