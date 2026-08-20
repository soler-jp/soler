<?php

namespace App\Livewire\Recurring;

use App\Models\BusinessUnit;
use App\Models\RecurringTransactionPlan;
use App\Models\Transaction;
use App\Services\RecurringExpenseRealizationService;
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
        $data = $this->inputs[$transactionId] ?? [];

        $validated = validator($data, [
            'amount' => ['required', 'integer', 'min:1'],
            'business_ratio' => ['nullable', 'integer', 'min:1', 'max:100'],
            'credit_sub_account_id' => ['required', $unit->subAccountExistsRule()],
            'date' => ['required', 'date'],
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

        $serviceInput = [
            'amount' => $validated['amount'],
            'payment_date' => $validated['date'],
            'payment_sub_account_id' => $validated['credit_sub_account_id'],
        ];

        if (array_key_exists('business_ratio', $validated) && $validated['business_ratio'] !== null) {
            $serviceInput['business_ratio'] = $validated['business_ratio'];
        }

        try {
            app(RecurringExpenseRealizationService::class)->realize($transaction, $serviceInput, $actor);
        } catch (ValidationException $e) {
            foreach ($e->errors() as $field => $messages) {
                $inputField = match ($field) {
                    'payment_date' => 'date',
                    'payment_sub_account_id' => 'credit_sub_account_id',
                    default => $field,
                };

                foreach ($messages as $message) {
                    $this->addError("inputs.$transactionId.$inputField", $message);
                }
            }

            return;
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
