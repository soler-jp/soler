<?php

namespace App\Livewire\Recurring;

use App\Models\Account;
use App\Models\BusinessUnit;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\SubAccount;
use App\TodoHandlers\RecurringExpenseTodoHandler;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Livewire\Component;

class Form extends Component
{
    public const OTHER_TEMPLATE_KEY = 'other';

    /** @var array<string, mixed> */
    public array $form = [
        'name' => null,
        'interval' => 'monthly',
        'day_of_month' => null,
        'month_of_year' => null,
        'debit_sub_account_id' => null,
        'credit_sub_account_id' => null,
        'amount' => null,
        'tax_amount' => 0,
        'tax_type' => null,
        'business_ratio' => null,
        'start_month_type' => 'odd',
    ];

    public ?string $selectedTemplateKey = null;

    /** @var list<array{key:string,name:string,account_name:string,interval:string,tax_type:string,tax_type_locked:bool}> */
    public array $templates = [];

    public bool $isTaxable = false;

    // Livewire の hydrate で Model の setRelation/クロージャ eager load が失われるので、
    // paymentAccounts() の返り値は毎リクエスト hydrate() で再構築する（ExpenseForm/Standard と同じ暫定対処）。
    public Collection $creditAccounts;

    /** @var array<int, string> */
    public array $expenseSubAccountOptions = [];

    public ?int $defaultCreditSubAccountId = null;

    public function mount(): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();

        $this->isTaxable = (bool) $unit->currentFiscalYear?->is_taxable;

        $this->templates = array_map(fn (array $template): array => [
            'key' => $template['key'],
            'name' => __('recurring_transaction_plans.todo_card.defaults.'.$template['key']),
            'account_name' => $template['account_name'],
            'interval' => $template['interval'],
            'tax_type' => $template['tax_type'],
            'tax_type_locked' => $template['tax_type_locked'],
        ], RecurringExpenseTodoHandler::PLAN_TEMPLATES);

        $this->loadAccountCollections($unit);

        $this->defaultCreditSubAccountId = $this->flattenedCreditSubAccountIds()[0] ?? null;
        $this->form['credit_sub_account_id'] = $this->defaultCreditSubAccountId;

        $this->expenseSubAccountOptions = $unit->accounts()
            ->with(['subAccounts' => fn ($query) => $query->orderBy('sort_order')->orderBy('id')])
            ->where('type', Account::TYPE_EXPENSE)
            ->orderBy('name')
            ->get()
            ->flatMap(fn (Account $account): Collection => $account->subAccounts
                ->filter(fn (SubAccount $subAccount): bool => $subAccount->system_purpose === null
                    && $subAccount->visibility === SubAccount::VISIBILITY_STANDARD)
                ->map(fn (SubAccount $subAccount): array => [
                    'id' => $subAccount->id,
                    'label' => $account->name === $subAccount->name
                        ? $account->name
                        : $account->name.' - '.$subAccount->name,
                ]))
            ->mapWithKeys(fn (array $item): array => [$item['id'] => $item['label']])
            ->all();
    }

    public function hydrate(): void
    {
        $this->loadAccountCollections(auth()->user()->selectedBusinessUnitOrFail());
    }

    protected function loadAccountCollections(BusinessUnit $unit): void
    {
        $this->creditAccounts = $unit->paymentAccounts(BusinessUnit::PAYMENT_ACCOUNT_PRESET_PAYMENT);
    }

    /**
     * @return list<int>
     */
    protected function flattenedCreditSubAccountIds(): array
    {
        return $this->creditAccounts
            ->flatMap(fn (Account $account) => $account->subAccounts)
            ->map(fn (SubAccount $subAccount): int => $subAccount->id)
            ->values()
            ->all();
    }

    public function selectTemplate(string $key): void
    {
        $this->resetErrorBag();

        if ($this->selectedTemplateKey === $key) {
            $this->selectedTemplateKey = null;
            $this->resetForm();

            return;
        }

        $this->selectedTemplateKey = $key;

        if ($key === self::OTHER_TEMPLATE_KEY) {
            $this->resetForm();

            return;
        }

        $template = $this->templateConfigFor($key);

        if ($template === null) {
            $this->selectedTemplateKey = null;
            $this->resetForm();

            return;
        }

        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $debit = $unit->getSubAccountByName($template['account_name'], $template['account_name']);

        $this->form = [
            'name' => $template['name'],
            'interval' => $template['interval'],
            'day_of_month' => null,
            'month_of_year' => null,
            'debit_sub_account_id' => $debit?->id,
            'credit_sub_account_id' => $this->defaultCreditSubAccountId,
            'amount' => null,
            'tax_amount' => 0,
            'tax_type' => $this->isTaxable ? $template['tax_type'] : null,
            'business_ratio' => null,
            'start_month_type' => 'odd',
        ];
    }

    public function save(): void
    {
        $unit = auth()->user()->selectedBusinessUnitOrFail();
        $actor = auth()->user();

        $validated = $this->validate([
            'form.name' => ['required', 'string', 'max:255'],
            'form.debit_sub_account_id' => ['required', $unit->subAccountExistsRule()],
            'form.credit_sub_account_id' => ['nullable', $unit->subAccountExistsRule()],
            'form.amount' => ['required', 'integer', 'min:1'],
            'form.business_ratio' => ['nullable', 'integer', 'min:1', 'max:100'],
            'form.tax_amount' => ['nullable', 'integer', 'min:0'],
            'form.interval' => ['required', 'in:monthly,bimonthly,yearly'],
            'form.day_of_month' => ['required', 'integer', 'min:1', 'max:31'],
            'form.start_month_type' => ['required_if:form.interval,bimonthly', 'in:odd,even'],
            'form.month_of_year' => ['nullable', 'integer', 'min:1', 'max:12'],
            'form.tax_type' => ['nullable', 'string', 'max:50'],
        ])['form'];

        $amount = (int) $validated['amount'];
        $taxAmount = (int) ($validated['tax_amount'] ?? 0);
        $taxType = $validated['tax_type'] ?? null;

        // テンプレート経由（税込入力）のときだけ税抜へ分解する。
        // 「その他」および従来のテスト経路は入力値をそのまま保存する。
        if ($this->isTemplateGrossMode() && $this->isTaxableRate($taxType)) {
            [$amount, $taxAmount] = $this->splitGrossAmount($amount, $taxType);
        }

        $startMonth = null;

        if ($validated['interval'] === 'bimonthly') {
            $startMonth = ($validated['start_month_type'] ?? 'odd') === 'odd' ? 1 : 2;
        }

        try {
            DB::transaction(function () use ($unit, $validated, $actor, $amount, $taxAmount, $startMonth): void {
                $plan = $unit->createRecurringTransactionPlan([
                    'name' => $validated['name'],
                    'debit_sub_account_id' => $validated['debit_sub_account_id'],
                    'credit_sub_account_id' => $validated['credit_sub_account_id'] ?? null,
                    'amount' => $amount,
                    'interval' => $validated['interval'],
                    'day_of_month' => $validated['day_of_month'],
                    'month_of_year' => $validated['month_of_year'] ?? null,
                    'tax_amount' => $taxAmount,
                    'tax_type' => $validated['tax_type'] ?? null,
                    'business_ratio' => $validated['business_ratio'] ?? null,
                    'type' => RecurringTransactionPlan::TYPE_EXPENSE,
                    'start_month' => $startMonth,
                ], $actor);

                $unit->generatePlannedTransactionsForPlan(
                    $plan,
                    $unit->currentFiscalYear,
                    $actor,
                );
            });

            session()->flash('message', __('recurring_expense_form.messages.created'));
            $this->dispatch('plan-created');
            $this->selectedTemplateKey = null;
            $this->resetForm();
        } catch (\Throwable $e) {
            Log::error('定期取引の登録中にエラーが発生しました', [
                'error' => $e->getMessage(),
                'trace' => $e->getTraceAsString(),
            ]);

            session()->flash('error', __('recurring_expense_form.messages.error'));
        }
    }

    public function render(): View
    {
        return view('livewire.recurring.form');
    }

    /**
     * @return array{key:string,name:string,account_name:string,interval:string,tax_type:string,tax_type_locked:bool}|null
     */
    protected function templateConfigFor(string $key): ?array
    {
        foreach ($this->templates as $template) {
            if ($template['key'] === $key) {
                return $template;
            }
        }

        return null;
    }

    protected function resetForm(): void
    {
        $this->form = [
            'name' => null,
            'interval' => 'monthly',
            'day_of_month' => null,
            'month_of_year' => null,
            'debit_sub_account_id' => null,
            'credit_sub_account_id' => $this->defaultCreditSubAccountId,
            'amount' => null,
            'tax_amount' => 0,
            'tax_type' => null,
            'business_ratio' => null,
            'start_month_type' => 'odd',
        ];
    }

    protected function isTemplateGrossMode(): bool
    {
        return $this->selectedTemplateKey !== null
            && $this->selectedTemplateKey !== self::OTHER_TEMPLATE_KEY;
    }

    protected function isTaxableRate(?string $taxType): bool
    {
        return in_array(
            $taxType,
            [JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8],
            true,
        );
    }

    /**
     * @return array{0:int,1:int}
     */
    protected function splitGrossAmount(int $grossAmount, string $taxType): array
    {
        $rate = match ($taxType) {
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10 => 10,
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8 => 8,
            default => 0,
        };

        if ($rate === 0) {
            return [$grossAmount, 0];
        }

        $netAmount = intdiv($grossAmount * 100, 100 + $rate);

        return [$netAmount, $grossAmount - $netAmount];
    }
}
