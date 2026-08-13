<?php

namespace App\Livewire\Recurring;

use App\Models\Account;
use App\Models\BusinessUnit;
use App\Models\RecurringTransactionPlan;
use Illuminate\Support\Collection;
use Livewire\Component;

class Form extends Component
{
    public array $form = [
        'name' => null,
        'interval' => 'monthly',
        'day_of_month' => null,
        'month_of_year' => null,
        'type' => RecurringTransactionPlan::TYPE_EXPENSE,
        'debit_sub_account_id' => null,
        'credit_sub_account_id' => null,
        'amount' => null,
        'tax_amount' => 0,
        'tax_type' => null,
        'business_ratio' => null,
        'start_month_type' => 'odd',
    ];

    public Collection $expenseAccounts; // type = 'expense'

    // TODO: `paymentAccounts()` の setRelation / クロージャ eager load が Livewire の
    // hydrate で失われる。ExpenseForm/Standard の hydrate() 回避策と同じ問題を抱えるので、
    // BusinessUnit を VO / 配列返しに移したタイミングでこの public プロパティも整理する。
    public Collection $creditAccounts; // name in ['その他の預金', '現金', '事業主借', '買掛金']

    public function mount()
    {
        $this->date = now()->toDateString();

        $unit = auth()->user()->selectedBusinessUnitOrFail();

        $this->expenseAccounts = $unit->accounts()
            ->with('subAccounts')
            ->where('type', Account::TYPE_EXPENSE)
            ->orderBy('name')
            ->get();

        $this->creditAccounts = $unit->paymentAccounts(BusinessUnit::PAYMENT_ACCOUNT_PRESET_PAYMENT);
    }

    public function save()
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();

        $validated = $this->validate([
            'form.name' => ['required', 'string', 'max:255'],
            'form.debit_sub_account_id' => ['required', $unit->subAccountExistsRule()],
            'form.credit_sub_account_id' => ['nullable', $unit->subAccountExistsRule()],
            'form.amount' => ['required', 'integer', 'min:0'],
            'form.business_ratio' => ['nullable', 'integer', 'min:1', 'max:100'],
            'form.tax_amount' => ['required', 'integer', 'min:0'],
            'form.interval' => ['required', 'in:monthly,bimonthly,yearly'],
            'form.day_of_month' => ['required', 'integer', 'min:1', 'max:31'],
            'form.start_month_type' => ['required_if:form.interval,bimonthly', 'in:odd,even'],
            'form.month_of_year' => ['nullable', 'integer', 'min:1', 'max:12'],
            'form.tax_amount' => ['nullable', 'integer', 'min:0'],
            'form.tax_type' => ['nullable', 'string', 'max:50'],
        ]);

        try {
            \DB::transaction(function () use ($unit, $validated) {
                $form = $validated['form'];
                $actor = auth()->user();

                $plan = $unit->createRecurringTransactionPlan([
                    'name' => $form['name'],
                    'debit_sub_account_id' => $form['debit_sub_account_id'],
                    'credit_sub_account_id' => $form['credit_sub_account_id'] ?? null,
                    'amount' => $form['amount'],
                    'interval' => $form['interval'],
                    'day_of_month' => $form['day_of_month'],
                    'month_of_year' => $form['month_of_year'],
                    'tax_amount' => $form['tax_amount'],
                    'tax_type' => $form['tax_type'],
                    'business_ratio' => $form['business_ratio'],
                    'type' => RecurringTransactionPlan::TYPE_EXPENSE,
                    'start_month' => $form['interval'] === 'bimonthly'
                        ? ($form['start_month_type'] === 'odd' ? 1 : 2)
                        : null,
                ], $actor);

                $unit->generatePlannedTransactionsForPlan(
                    $plan,
                    $unit->currentFiscalYear,
                    $actor,
                );
            });

            session()->flash('message', '定期取引を登録しました');
            $this->dispatch('plan-created');
            $this->reset('form');
        } catch (\Throwable $e) {
            \Log::error('定期取引の登録中にエラーが発生しました', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            session()->flash('error', '登録中にエラーが発生しました。もう一度お試しください。');
        }
    }

    public function render()
    {

        return view('livewire.recurring.form');
    }
}
