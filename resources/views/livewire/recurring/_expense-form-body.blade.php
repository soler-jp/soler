@php
    use App\Models\JournalEntry;

    $intervalOptions = collect(__('recurring_transaction_plans.todo_card.options.interval'))->all();
    $monthTypeOptions = collect(__('recurring_transaction_plans.todo_card.options.month_type'))->all();
    $taxTypeOptions = [
        JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => __('recurring_transaction_plans.todo_card.options.tax_type.taxable_10'),
        JournalEntry::TAX_TYPE_EXEMPT => __('recurring_transaction_plans.todo_card.options.tax_type.exempt'),
    ];

    $creditSubAccountOptions = collect($creditAccounts)
        ->flatMap(fn ($account) => $account->subAccounts)
        ->mapWithKeys(fn ($subAccount) => [$subAccount->id => $subAccount->displayName()])
        ->all();
@endphp

<div class="px-4 pb-4 pt-1 space-y-3">
    <div class="flex flex-wrap gap-3">
        <x-ui.field class="flex-1 min-w-[14rem]" :label="__('recurring_expense_form.fields.name')"
            :error="$errors->first('form.name')">
            <input type="text" wire:model.defer="form.name"
                class="block w-full px-3 py-2 text-sm bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
        </x-ui.field>
    </div>

    <x-ui.field :label="__('recurring_expense_form.fields.credit_sub_account_id')"
        :error="$errors->first('form.credit_sub_account_id')">
        <x-ui.option-group :options="$creditSubAccountOptions" :selected="$form['credit_sub_account_id']"
            wire-set="form.credit_sub_account_id" />
    </x-ui.field>

    @if ($showExpensePicker)
        <x-ui.field :label="__('recurring_expense_form.fields.debit_sub_account_id')"
            :error="$errors->first('form.debit_sub_account_id')">
            <x-ui.option-group :options="$expenseSubAccountOptions" :selected="$form['debit_sub_account_id']"
                wire-set="form.debit_sub_account_id" />
        </x-ui.field>
    @else
        @error('form.debit_sub_account_id')
            <div class="text-xs text-status-danger-fg">{{ $message }}</div>
        @enderror
    @endif

    <div class="flex flex-wrap items-end gap-3">
        <x-ui.field class="w-44" :label="__('recurring_expense_form.fields.amount')"
            :help="__('recurring_expense_form.help.amount')" :error="$errors->first('form.amount')">
            <x-ui.amount-input wire:model.defer="form.amount" />
        </x-ui.field>

        @if ($isTaxable)
            <x-ui.field :label="__('recurring_expense_form.fields.tax_type')"
                :error="$errors->first('form.tax_type')">
                <x-ui.option-group variant="segmented" :options="$taxTypeOptions" :selected="$form['tax_type']"
                    wire-set="form.tax_type" />
            </x-ui.field>
        @endif
    </div>

    @if ($selectedTemplateKey === 'rent' && $isTaxable)
        <div class="text-xs text-content-muted space-y-1 rounded-control border border-line bg-surface px-3 py-2">
            <p>{{ __('recurring_transaction_plans.todo_card.help.rent_tax_type_residential') }}</p>
            <p>{{ __('recurring_transaction_plans.todo_card.help.rent_tax_type_business') }}</p>
            <p>
                <a href="{{ __('recurring_transaction_plans.todo_card.help.rent_tax_type_source_url') }}"
                    target="_blank" rel="noopener noreferrer" class="text-link hover:underline">
                    {{ __('recurring_transaction_plans.todo_card.help.rent_tax_type_source_label') }}
                </a>
            </p>
        </div>
    @endif

    <div class="flex flex-wrap items-end gap-3">
        <x-ui.field :label="__('recurring_expense_form.fields.interval')"
            :error="$errors->first('form.interval')">
            <x-ui.option-group variant="segmented" :options="$intervalOptions" :selected="$form['interval']"
                wire-set="form.interval" />
        </x-ui.field>

        @if ($form['interval'] === 'bimonthly')
            <x-ui.field :label="__('recurring_expense_form.fields.start_month_type')"
                :error="$errors->first('form.start_month_type')">
                <x-ui.option-group variant="segmented" :options="$monthTypeOptions"
                    :selected="$form['start_month_type']" wire-set="form.start_month_type" />
            </x-ui.field>
        @endif

        @if ($form['interval'] === 'yearly')
            <x-ui.field class="w-24" :label="__('recurring_expense_form.fields.month_of_year')"
                :error="$errors->first('form.month_of_year')">
                <input type="text" wire:model.defer="form.month_of_year" inputmode="numeric" pattern="\d*"
                    maxlength="2"
                    class="block w-full px-3 py-2 text-base text-center tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
            </x-ui.field>
        @endif

        <x-ui.field class="w-24" :label="__('recurring_expense_form.fields.day_of_month')"
            :error="$errors->first('form.day_of_month')">
            <input type="text" wire:model.defer="form.day_of_month" inputmode="numeric" pattern="\d*" maxlength="2"
                class="block w-full px-3 py-2 text-base text-center tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
        </x-ui.field>
    </div>

    <x-ui.field class="w-56" :label="__('recurring_expense_form.fields.business_ratio')"
        :help="__('recurring_expense_form.help.business_ratio')" :error="$errors->first('form.business_ratio')">
        <div class="flex items-center gap-2">
            <input type="text" wire:model.defer="form.business_ratio" inputmode="numeric" pattern="\d*"
                maxlength="3"
                class="block w-24 px-3 py-2 text-base text-right tabular-nums bg-surface text-content border border-line rounded-control focus:outline-none focus:ring-2 focus:ring-focus">
            <span class="text-sm text-content-muted">%</span>
        </div>
    </x-ui.field>

    <div class="flex justify-end pt-1">
        <x-ui.button variant="confirm" type="button" wire:click="save">
            {{ __('recurring_expense_form.actions.submit') }}
        </x-ui.button>
    </div>
</div>
