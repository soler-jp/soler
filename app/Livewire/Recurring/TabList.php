<?php

namespace App\Livewire\Recurring;

use App\Models\BusinessUnit;
use App\Models\RecurringTransactionPlan;
use App\Models\Transaction;
use App\Support\PaymentSource\PaymentAccountGroup;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class TabList extends Component
{
    public ?int $selectedPlanId = null;

    public array $inputs = [];

    /**
     * @var Collection<int, PaymentAccountGroup>
     */
    public Collection $creditAccounts;

    public function mount()
    {
        $user = Auth::user();
        $unit = $user->selectedBusinessUnitOrFail();

        $this->creditAccounts = $unit->paymentSourceGroups(BusinessUnit::PAYMENT_ACCOUNT_PRESET_PAYMENT);
    }

    public function selectPlan(int $planId)
    {
        $this->selectedPlanId = $planId;
    }

    public function confirm(int $transactionId)
    {
        $actor = Auth::user();
        $unit = $actor->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;
        $data = $this->inputs[$transactionId] ?? [];
        $date = $data['date'] ?? null;

        $validated = validator($data, [
            'amount' => ['required', 'integer', 'min:1'],
            'business_ratio' => ['nullable', 'integer', 'min:1', 'max:100'],
            'credit_sub_account_id' => ['required', $unit->subAccountExistsRule()],
            'date' => ['nullable', 'date'],
        ])->validate();

        $transaction = Transaction::query()
            ->with('recurringTransactionPlan')
            ->whereKey($transactionId)
            ->first();

        if (! $transaction) {
            return;
        }

        $plan = $transaction->recurringTransactionPlan;

        if (! $plan || $plan->business_unit_id !== $unit->id || $plan->type !== RecurringTransactionPlan::TYPE_EXPENSE) {
            return;
        }

        try {
            $transaction = $plan->confirmTransaction($transactionId, $validated, $actor);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                foreach ($messages as $message) {
                    $this->addError("inputs.$transactionId.$field", $message);
                }
            }

            return;
        }

        if (! $transaction) {
            return;
        }

        if ($date !== null) {
            Transaction::query()
                ->whereKey($transactionId)
                ->update([
                    'date' => $date,
                    'updated_at' => now(),
                ]);
        }

        unset($this->inputs[$transactionId]);
    }

    public function skip(int $transactionId): void
    {
        $actor = Auth::user();
        $unit = $actor->selectedBusinessUnitOrFail();

        $transaction = Transaction::query()
            ->with('recurringTransactionPlan')
            ->whereKey($transactionId)
            ->first();

        if (! $transaction) {
            return;
        }

        $plan = $transaction->recurringTransactionPlan;

        if (! $plan || $plan->business_unit_id !== $unit->id || $plan->type !== RecurringTransactionPlan::TYPE_EXPENSE) {
            return;
        }

        $plan->skipPlannedTransaction($transactionId, $actor);

        unset($this->inputs[$transactionId]);
    }

    public function unskip(int $transactionId): void
    {
        $actor = Auth::user();
        $unit = $actor->selectedBusinessUnitOrFail();

        $transaction = Transaction::query()
            ->with('recurringTransactionPlan')
            ->whereKey($transactionId)
            ->first();

        if (! $transaction) {
            return;
        }

        $plan = $transaction->recurringTransactionPlan;

        if (! $plan || $plan->business_unit_id !== $unit->id || $plan->type !== RecurringTransactionPlan::TYPE_EXPENSE) {
            return;
        }

        $plan->unskipPlannedTransaction($transactionId, $actor);
    }

    public function render()
    {
        $user = Auth::user();
        $unit = $user->selectedBusinessUnitOrFail();
        $fiscalYear = $unit->currentFiscalYear;

        $plans = $unit->recurringTransactionPlans()
            ->where('type', RecurringTransactionPlan::TYPE_EXPENSE)
            ->orderBy('day_of_month')
            ->get();

        $selectedPlan = $plans->firstWhere('id', $this->selectedPlanId)
            ?? $plans->first();

        $this->selectedPlanId = $selectedPlan?->id;

        $transactions = $selectedPlan
            ? $selectedPlan->transactions()
                ->with('journalEntries')
                ->whereBetween('date', [$fiscalYear->start_date, $fiscalYear->end_date])
                ->orderBy('date')
                ->get()
            : collect();

        foreach ($transactions as $tx) {
            if ($tx->is_planned) {
                $credit = $tx->journalEntries->where('type', 'credit')->first();

                $this->inputs[$tx->id]['amount'] ??= $tx->recurringTransactionPlan?->gross_amount ?? $tx->total_amount;
                $this->inputs[$tx->id]['business_ratio'] ??= $tx->business_ratio ?? $tx->recurringTransactionPlan?->business_ratio;
                $this->inputs[$tx->id]['credit_sub_account_id'] ??= $credit?->sub_account_id;
                $this->inputs[$tx->id]['date'] ??= $tx->date->format('Y-m-d');
            }
        }

        return view('livewire.recurring.tab-list', [
            'plans' => $plans,
            'selectedPlan' => $selectedPlan,
            'transactions' => $transactions,
            'creditAccounts' => $this->creditAccounts,
        ]);
    }
}
