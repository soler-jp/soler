<?php

namespace App\Livewire\Pages;

use App\Data\CounterpartySelection;
use App\Data\CreditCardLineCounterpartyOptions;
use App\Models\Counterparty;
use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\SubAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Services\CounterpartyAliasSuggester;
use Carbon\CarbonImmutable;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use Livewire\Component;

class CreditCardShow extends Component
{
    public CreditCard $creditCard;

    public ?string $activeYearKey = null;

    public ?int $activeStatementId = null;

    /**
     * @var array<int, array{debit_sub_account_id: ?int, recurring_planned_transaction_id: ?int, memo: string, tax_option: string, business_ratio: int, counterparty_id: ?int, counterparty_candidate: string, counterparty_name: string, counterparty_none: bool}>
     */
    public array $lineForms = [];

    public ?int $expandedPickerLineId = null;

    public ?int $expandedRecurringLineId = null;

    public ?int $expandedCounterpartyLineId = null;

    public bool $showTaxColumn = false;

    public bool $showBusinessRatioColumn = false;

    public const TAX_OPTION_10 = '10';

    public const TAX_OPTION_8 = '8';

    public const TAX_OPTION_EXEMPT = 'exempt';

    public const TAX_OPTIONS = [
        self::TAX_OPTION_10,
        self::TAX_OPTION_8,
        self::TAX_OPTION_EXEMPT,
    ];

    public function mount(CreditCard $creditCard, ?int $preferredStatementId = null): void
    {
        $businessUnit = auth()->user()->selectedBusinessUnitOrFail();

        abort_unless($creditCard->business_unit_id === $businessUnit->id, 404);

        $this->creditCard = $creditCard;
        $statements = $this->statements();
        $preferredStatement = is_int($preferredStatementId)
            ? $statements->firstWhere('id', $preferredStatementId)
            : null;
        $latestStatement = $preferredStatement instanceof CreditCardStatement ? $preferredStatement : $statements->first();

        $this->activeStatementId = $latestStatement?->id;
        $this->activeYearKey = $this->defaultYearKey($latestStatement);
        $this->syncActiveStatementForYear($statements);
    }

    public function selectStatement(int $statementId): void
    {
        /** @var CreditCardStatement|null $statement */
        $statement = $this->creditCard->statements()->find($statementId);

        if (! $statement instanceof CreditCardStatement) {
            return;
        }

        $this->activeStatementId = $statement->id;
        $this->activeYearKey = $this->yearOptionForStatement($statement)['key'] ?? $this->activeYearKey;
    }

    public function selectYear(string $yearKey): void
    {
        if (! $this->yearOptions()->contains(fn (array $yearOption): bool => $yearOption['key'] === $yearKey)) {
            return;
        }

        $this->activeYearKey = $yearKey;
        $this->syncActiveStatementForYear();
    }

    public function selectPreviousYear(): void
    {
        $yearKeys = $this->yearOptions()->pluck('key')->values();
        $currentIndex = $yearKeys->search($this->activeYearKey);

        if (! is_int($currentIndex) || ! $yearKeys->has($currentIndex + 1)) {
            return;
        }

        $this->selectYear((string) $yearKeys[$currentIndex + 1]);
    }

    public function selectNextYear(): void
    {
        $yearKeys = $this->yearOptions()->pluck('key')->values();
        $currentIndex = $yearKeys->search($this->activeYearKey);

        if (! is_int($currentIndex) || $currentIndex === 0) {
            return;
        }

        $this->selectYear((string) $yearKeys[$currentIndex - 1]);
    }

    public function selectDebitSubAccount(int $lineId, int $subAccountId): void
    {
        $this->ensureLineForm($lineId);
        $this->lineForms[$lineId]['debit_sub_account_id'] = $subAccountId;
        $this->lineForms[$lineId]['recurring_planned_transaction_id'] = null;
        $this->resetErrorBag('lineForms.'.$lineId.'.debit_sub_account_id');
        $this->resetErrorBag('lineForms.'.$lineId.'.recurring_planned_transaction_id');
        $this->resetErrorBag('lineForms.'.$lineId);
    }

    public function selectRecurringPlannedTransaction(int $lineId, int $plannedTransactionId): void
    {
        $this->ensureLineForm($lineId);
        $this->lineForms[$lineId]['recurring_planned_transaction_id'] = $plannedTransactionId;
        $this->lineForms[$lineId]['debit_sub_account_id'] = null;
        $this->resetErrorBag('lineForms.'.$lineId.'.recurring_planned_transaction_id');
        $this->resetErrorBag('lineForms.'.$lineId.'.debit_sub_account_id');
        $this->resetErrorBag('lineForms.'.$lineId);
    }

    public function togglePickerExpanded(int $lineId): void
    {
        $this->expandedPickerLineId = $this->expandedPickerLineId === $lineId ? null : $lineId;
    }

    /**
     * 既存 CP ボタン (radio) を選択。他 3 フィールドをクリアする。
     */
    public function selectExistingCounterparty(int $lineId, int $counterpartyId): void
    {
        $this->ensureLineForm($lineId);
        $this->lineForms[$lineId]['counterparty_id'] = $counterpartyId;
        $this->lineForms[$lineId]['counterparty_candidate'] = '';
        $this->lineForms[$lineId]['counterparty_name'] = '';
        $this->lineForms[$lineId]['counterparty_none'] = false;
        $this->resetCounterpartyErrors($lineId);
    }

    /**
     * parse 候補ボタン (radio) を選択。他 3 フィールドをクリアする。
     */
    public function selectParseCandidate(int $lineId, string $name): void
    {
        $this->ensureLineForm($lineId);
        $this->lineForms[$lineId]['counterparty_id'] = null;
        $this->lineForms[$lineId]['counterparty_candidate'] = $name;
        $this->lineForms[$lineId]['counterparty_name'] = '';
        $this->lineForms[$lineId]['counterparty_none'] = false;
        $this->resetCounterpartyErrors($lineId);
    }

    /**
     * 「指定しない」ボタン (radio) を選択。CP 系フィールドを全部クリアして none=true にする。
     */
    public function setCounterpartyNone(int $lineId): void
    {
        $this->ensureLineForm($lineId);
        $this->lineForms[$lineId]['counterparty_id'] = null;
        $this->lineForms[$lineId]['counterparty_candidate'] = '';
        $this->lineForms[$lineId]['counterparty_name'] = '';
        $this->lineForms[$lineId]['counterparty_none'] = true;
        $this->resetCounterpartyErrors($lineId);
    }

    /**
     * 既存 CP 一覧の expand toggle。
     */
    public function toggleCounterpartyExpanded(int $lineId): void
    {
        $this->expandedCounterpartyLineId = $this->expandedCounterpartyLineId === $lineId ? null : $lineId;
    }

    /**
     * 自由入力欄に typing された瞬間、他 3 フィールドをクリアする (radio 排他)。
     * Livewire の updated lifecycle から呼ばれる。
     */
    public function updated(string $property, mixed $value): void
    {
        if (preg_match('/^lineForms\.(\d+)\.counterparty_name$/', $property, $matches) !== 1) {
            return;
        }

        $lineId = (int) $matches[1];
        if (! isset($this->lineForms[$lineId])) {
            return;
        }

        $this->lineForms[$lineId]['counterparty_id'] = null;
        $this->lineForms[$lineId]['counterparty_candidate'] = '';
        $this->lineForms[$lineId]['counterparty_none'] = false;
    }

    private function resetCounterpartyErrors(int $lineId): void
    {
        $this->resetErrorBag('lineForms.'.$lineId.'.counterparty_id');
        $this->resetErrorBag('lineForms.'.$lineId.'.counterparty_candidate');
        $this->resetErrorBag('lineForms.'.$lineId.'.counterparty_name');
        $this->resetErrorBag('lineForms.'.$lineId.'.counterparty_none');
    }

    public function toggleRecurringExpanded(int $lineId): void
    {
        $this->expandedRecurringLineId = $this->expandedRecurringLineId === $lineId ? null : $lineId;
    }

    public function toggleTaxColumn(): void
    {
        $this->showTaxColumn = ! $this->showTaxColumn;
    }

    public function toggleBusinessRatioColumn(): void
    {
        $this->showBusinessRatioColumn = ! $this->showBusinessRatioColumn;
    }

    public function registerLine(int $lineId): void
    {
        /** @var CreditCardStatementLine|null $line */
        $line = $this->creditCard->statements()
            ->with('lines')
            ->get()
            ->flatMap(fn (CreditCardStatement $statement) => $statement->lines)
            ->firstWhere('id', $lineId);

        if (! $line instanceof CreditCardStatementLine) {
            return;
        }

        $this->ensureLineForm($lineId);
        $this->resetErrorBag('lineForms.'.$lineId);
        $this->resetErrorBag('lineForms.'.$lineId.'.debit_sub_account_id');
        $this->resetErrorBag('lineForms.'.$lineId.'.recurring_planned_transaction_id');
        $form = $this->lineForms[$lineId];

        $ratio = (int) $form['business_ratio'];
        $businessRatioOverride = ($ratio > 0 && $ratio < 100) ? $ratio : null;

        if ($form['recurring_planned_transaction_id'] !== null) {
            $plannedTransactionId = (int) $form['recurring_planned_transaction_id'];

            $plannedTransaction = Transaction::query()
                ->where('is_planned', true)
                ->where('is_active', true)
                ->where('is_skipped', false)
                ->whereHas('recurringTransactionPlan', function ($query) {
                    $query->where('business_unit_id', auth()->user()->selectedBusinessUnitOrFail()->id)
                        ->where('type', RecurringTransactionPlan::TYPE_EXPENSE)
                        ->where('is_active', true);
                })
                ->find($plannedTransactionId);

            if (! $plannedTransaction instanceof Transaction) {
                $this->addError('lineForms.'.$lineId.'.recurring_planned_transaction_id', __('credit_cards.show.register.recurring.invalid_plan'));

                return;
            }

            $registerAttrs = [
                'memo' => $form['memo'] !== '' ? $form['memo'] : null,
                'tax_type' => $this->mapDebitTaxType($line, $form['tax_option']),
            ];

            if ($businessRatioOverride !== null) {
                $registerAttrs['business_ratio'] = $businessRatioOverride;
            }

            $this->applyCounterpartyToRegisterAttrs($line, $form, $registerAttrs);

            try {
                $line->registerTransactionAsRecurring($plannedTransaction, $registerAttrs, auth()->user());
            } catch (ValidationException $e) {
                foreach ($e->errors() as $messages) {
                    foreach ($messages as $message) {
                        $this->addError('lineForms.'.$lineId, $message);
                    }
                }

                return;
            }

            unset($this->lineForms[$lineId]);

            if ($this->expandedPickerLineId === $lineId) {
                $this->expandedPickerLineId = null;
            }

            if ($this->expandedRecurringLineId === $lineId) {
                $this->expandedRecurringLineId = null;
            }

            return;
        }

        if ($form['debit_sub_account_id'] === null) {
            $this->addError('lineForms.'.$lineId.'.debit_sub_account_id', __('credit_cards.show.register.select_account'));

            return;
        }

        $registerAttrs = [
            'debit_sub_account_id' => $form['debit_sub_account_id'],
            'memo' => $form['memo'] !== '' ? $form['memo'] : null,
            'tax_type' => $this->mapDebitTaxType($line, $form['tax_option']),
        ];

        if ($businessRatioOverride !== null) {
            $registerAttrs['business_ratio'] = $businessRatioOverride;
        }

        $this->applyCounterpartyToRegisterAttrs($line, $form, $registerAttrs);

        try {
            $line->registerTransaction($registerAttrs, auth()->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('lineForms.'.$lineId, $message);
                }
            }

            return;
        }

        unset($this->lineForms[$lineId]);

        if ($this->expandedPickerLineId === $lineId) {
            $this->expandedPickerLineId = null;
        }

        if ($this->expandedRecurringLineId === $lineId) {
            $this->expandedRecurringLineId = null;
        }
    }

    public function cancelLineRegistration(int $lineId): void
    {
        /** @var CreditCardStatementLine|null $line */
        $line = $this->creditCard->statements()
            ->with('lines')
            ->get()
            ->flatMap(fn (CreditCardStatement $statement) => $statement->lines)
            ->firstWhere('id', $lineId);

        if (! $line instanceof CreditCardStatementLine) {
            return;
        }

        try {
            $line->cancelTransactionRegistration(auth()->user());
        } catch (ValidationException $e) {
            foreach ($e->errors() as $messages) {
                foreach ($messages as $message) {
                    $this->addError('lineForms.'.$lineId, $message);
                }
            }
        }
    }

    public function render(): View
    {
        $statements = $this->statements();
        $yearOptions = $this->yearOptions();
        $yearKeys = $yearOptions->pluck('key')->values();
        $activeYear = $yearOptions->firstWhere('key', $this->activeYearKey);
        $activeYearIndex = is_array($activeYear)
            ? $yearKeys->search($activeYear['key'])
            : false;
        $statementTabs = collect($this->yearMonths($activeYear))
            ->map(function (CarbonImmutable $month) use ($statements): array {
                $statement = $statements->first(fn (CreditCardStatement $candidate): bool => $candidate->statement_year === (int) $month->format('Y')
                    && $candidate->statement_month === (int) $month->format('n'));

                return [
                    'id' => $statement?->id,
                    'label' => $month->isoFormat('M月'),
                    'is_available' => $statement instanceof CreditCardStatement,
                    'line_count' => $statement instanceof CreditCardStatement ? $this->activeLineCount($statement) : 0,
                ];
            });
        $activeStatement = $statements->firstWhere('id', $this->activeStatementId);
        $businessUnit = auth()->user()->selectedBusinessUnitOrFail();
        $expenseGroups = $businessUnit->expenseSubAccountGroups();
        $purchaseSubAccount = $businessUnit->defaultPurchaseSubAccount();
        $standardOptions = $this->buildPickerOptions($expenseGroups['standard']);
        if ($purchaseSubAccount instanceof SubAccount) {
            array_unshift($standardOptions, [
                'id' => $purchaseSubAccount->id,
                'label' => __('credit_cards.show.register.purchase_label'),
            ]);
        }

        $activeYearStart = is_array($activeYear) ? CarbonImmutable::parse($activeYear['start_date'])->startOfDay() : null;
        $activeYearEnd = is_array($activeYear) ? CarbonImmutable::parse($activeYear['end_date'])->endOfDay() : null;
        $activeYearNumber = is_array($activeYear) ? (int) $activeYear['sort_year'] : null;

        $creditSubAccountId = $this->creditCard->defaultCreditSubAccountId();
        $unconfirmedPlannedTransactions = $this->unconfirmedPlannedTransactionsByPlan();

        return view('livewire.pages.credit-card-show', [
            'activeYearLabel' => $activeYear['label'] ?? null,
            'activeYearNumber' => $activeYearNumber,
            'hasAnyStatements' => $statements->isNotEmpty(),
            'hasPreviousYear' => is_int($activeYearIndex) && $yearKeys->has($activeYearIndex + 1),
            'hasNextYear' => is_int($activeYearIndex) && $activeYearIndex > 0,
            'statementTabs' => $statementTabs->all(),
            'activeStatement' => $activeStatement,
            'lines' => $activeStatement instanceof CreditCardStatement
                ? $this->statementLines($activeStatement, $activeYearStart, $activeYearEnd, $creditSubAccountId, $unconfirmedPlannedTransactions)
                : [],
            'standardExpenseSubAccounts' => $standardOptions,
            'expandedExpenseSubAccounts' => $this->buildPickerOptions($expenseGroups['expanded']),
            'isTaxable' => $this->currentFiscalYearIsTaxable(),
            'counterpartyOptions' => $this->counterpartyOptions(),
        ]);
    }

    /**
     * 現在の事業体の CP 一覧 (datalist / typeahead 用)。id と表示名だけ抜く。
     *
     * @return array<int, array{id: int, name: string}>
     */
    private function counterpartyOptions(): array
    {
        return auth()->user()->selectedBusinessUnitOrFail()
            ->counterparties()
            ->orderBy('name')
            ->get(['id', 'name'])
            ->map(fn (Counterparty $counterparty): array => [
                'id' => (int) $counterparty->id,
                'name' => (string) $counterparty->name,
            ])
            ->all();
    }

    /**
     * @return Collection<int, RecurringTransactionPlan>
     */
    private function activeExpensePlans(): Collection
    {
        $businessUnit = auth()->user()->selectedBusinessUnitOrFail();

        return $businessUnit->recurringTransactionPlans()
            ->where('type', RecurringTransactionPlan::TYPE_EXPENSE)
            ->where('is_active', true)
            ->orderBy('name')
            ->get();
    }

    /**
     * Active expense plans with their eager-loaded unconfirmed planned transactions and fiscal years.
     *
     * @return Collection<int, RecurringTransactionPlan>
     */
    private function unconfirmedPlannedTransactionsByPlan(): Collection
    {
        return $this->activeExpensePlans()
            ->load(['transactions' => function ($query): void {
                $query->where('is_planned', true)
                    ->where('is_active', true)
                    ->where('is_skipped', false)
                    ->with('fiscalYear');
            }]);
    }

    /**
     * @param  Collection<int, RecurringTransactionPlan>  $plansWithPlanned
     * @return array{default: array<int, array{id: int, plan_id: int, plan_name: string, period_label: string, planned_date: string, matches_card: bool}>, extra: array<int, array{id: int, plan_id: int, plan_name: string, period_label: string, planned_date: string, matches_card: bool}>}
     */
    private function buildRecurringOptionsFor(
        CreditCardStatementLine $line,
        ?int $creditSubAccountId,
        Collection $plansWithPlanned,
    ): array {
        $usedOn = $line->used_on;

        if ($usedOn === null) {
            return ['default' => [], 'extra' => []];
        }

        $target = CarbonImmutable::parse($usedOn)->startOfDay();
        $defaultWindowEnd = $target->addMonth()->endOfMonth();

        $options = [];

        foreach ($plansWithPlanned as $plan) {
            $matchesCard = $creditSubAccountId !== null
                && (int) $plan->credit_sub_account_id === (int) $creditSubAccountId;

            foreach ($plan->transactions as $plannedTransaction) {
                $fiscalYear = $plannedTransaction->fiscalYear;

                if (! $fiscalYear || $fiscalYear->start_date === null || $fiscalYear->end_date === null) {
                    continue;
                }

                $start = CarbonImmutable::parse($fiscalYear->start_date)->startOfDay();
                $end = CarbonImmutable::parse($fiscalYear->end_date)->endOfDay();

                if (! $target->betweenIncluded($start, $end)) {
                    continue;
                }

                $plannedDate = CarbonImmutable::parse($plannedTransaction->date)->startOfDay();

                $options[] = [
                    'id' => (int) $plannedTransaction->id,
                    'plan_id' => (int) $plan->id,
                    'plan_name' => (string) $plan->name,
                    'period_label' => $plan->plannedPeriodLabel(Carbon::parse($plannedTransaction->date)),
                    'planned_date' => $plannedDate->toDateString(),
                    'matches_card' => $matchesCard,
                    'is_default' => $plannedDate->lessThanOrEqualTo($defaultWindowEnd),
                ];
            }
        }

        usort($options, function (array $a, array $b): int {
            if ($a['matches_card'] !== $b['matches_card']) {
                return $a['matches_card'] ? -1 : 1;
            }

            $planNameCompare = strcmp($a['plan_name'], $b['plan_name']);

            if ($planNameCompare !== 0) {
                return $planNameCompare;
            }

            return strcmp($a['planned_date'], $b['planned_date']);
        });

        $default = [];
        $extra = [];

        foreach ($options as $option) {
            $isDefault = $option['is_default'];
            unset($option['is_default']);

            if ($isDefault) {
                $default[] = $option;
            } else {
                $extra[] = $option;
            }
        }

        return ['default' => $default, 'extra' => $extra];
    }

    /**
     * @param  Collection<int, SubAccount>  $subAccounts
     * @return array<int, array{id: int, label: string}>
     */
    private function buildPickerOptions(Collection $subAccounts): array
    {
        return $subAccounts
            ->map(fn (SubAccount $subAccount): array => [
                'id' => $subAccount->id,
                'label' => $subAccount->displayName(),
            ])
            ->values()
            ->all();
    }

    private function ensureLineForm(int $lineId): void
    {
        if (! isset($this->lineForms[$lineId])) {
            $this->lineForms[$lineId] = [
                'debit_sub_account_id' => null,
                'recurring_planned_transaction_id' => null,
                'memo' => '',
                'tax_option' => self::TAX_OPTION_10,
                'business_ratio' => 100,
                'counterparty_id' => null,
                'counterparty_candidate' => '',
                'counterparty_name' => '',
                'counterparty_none' => false,
            ];

            return;
        }

        $this->lineForms[$lineId] = array_merge([
            'debit_sub_account_id' => null,
            'recurring_planned_transaction_id' => null,
            'memo' => '',
            'tax_option' => self::TAX_OPTION_10,
            'business_ratio' => 100,
            'counterparty_id' => null,
            'counterparty_candidate' => '',
            'counterparty_name' => '',
            'counterparty_none' => false,
        ], $this->lineForms[$lineId]);
    }

    /**
     * form の 4 フィールドを CounterpartySelection に変換し、priority に従って
     * registerAttrs へ反映する。学習済み exact 一致がある行では、ユーザーが radio を
     * 何も触っていないとき fallback として exact の CP を採用する。
     *
     * @param  array<string, mixed>  $form
     * @param  array<string, mixed>  $registerAttrs
     */
    private function applyCounterpartyToRegisterAttrs(
        CreditCardStatementLine $line,
        array $form,
        array &$registerAttrs,
    ): void {
        $selection = CounterpartySelection::fromForm($form);
        $exactSuggestionCpId = $this->exactSuggestionCounterpartyIdFor($line);

        foreach ($selection->toRegisterAttrs($exactSuggestionCpId) as $key => $value) {
            $registerAttrs[$key] = $value;
        }
    }

    /**
     * 明細行に対して alias exact 一致がある場合の CP id (登録時 fallback 用)。
     * suggest() が失敗しても致命エラーにせず null を返す。
     */
    private function exactSuggestionCounterpartyIdFor(CreditCardStatementLine $line): ?int
    {
        try {
            $result = app(CounterpartyAliasSuggester::class)->suggest($line, auth()->user());
        } catch (\Throwable) {
            return null;
        }

        if (! $result->hasSuggestion() || ! $result->suggestion->isExact()) {
            return null;
        }

        return (int) $result->suggestion->counterparty->id;
    }

    private function mapDebitTaxType(CreditCardStatementLine $line, string $option): string
    {
        $isTaxable = $this->resolveIsTaxableFor($line);

        return match ($option) {
            self::TAX_OPTION_10 => $isTaxable
                ? JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10
                : JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
            self::TAX_OPTION_8 => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
            self::TAX_OPTION_EXEMPT => JournalEntry::TAX_TYPE_EXEMPT,
            default => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        };
    }

    private function resolveIsTaxableFor(CreditCardStatementLine $line): bool
    {
        $businessUnit = $line->statement?->creditCard?->businessUnit;
        $usedOn = $line->used_on;

        if ($businessUnit === null || $usedOn === null) {
            return (bool) ($businessUnit?->currentFiscalYear?->is_taxable ?? false);
        }

        $fiscalYear = FiscalYear::findForDate($businessUnit, $usedOn);

        return (bool) ($fiscalYear?->is_taxable ?? $businessUnit->currentFiscalYear?->is_taxable ?? false);
    }

    private function currentFiscalYearIsTaxable(): bool
    {
        $businessUnit = auth()->user()->selectedBusinessUnitOrFail();

        return (bool) ($businessUnit->currentFiscalYear?->is_taxable ?? false);
    }

    /**
     * @return Collection<int, CreditCardStatement>
     */
    private function statements(): Collection
    {
        return $this->creditCard->statements()
            ->with('lines')
            ->orderByDesc('statement_year')
            ->orderByDesc('statement_month')
            ->get();
    }

    /**
     * @param  Collection<int, RecurringTransactionPlan>  $plansWithPlanned
     * @return array<int, array{id: int, key: string, used_on: string, description: string, amount: string, status: string, status_label: string, is_unreviewed: bool, is_registered: bool, registered_account_label: ?string, counterparty_name: ?string, memo: ?string, is_out_of_range: bool, recurring_options: array{default: array<int, array{id: int, plan_id: int, plan_name: string, period_label: string, planned_date: string, matches_card: bool}>, extra: array<int, array{id: int, plan_id: int, plan_name: string, period_label: string, planned_date: string, matches_card: bool}>}, counterparty_options: ?CreditCardLineCounterpartyOptions}>
     */
    private function statementLines(
        CreditCardStatement $statement,
        ?CarbonImmutable $activeYearStart = null,
        ?CarbonImmutable $activeYearEnd = null,
        ?int $creditSubAccountId = null,
        ?Collection $plansWithPlanned = null,
    ): array {
        $lines = $statement->lines
            ->where('is_active', true)
            ->sortBy([
                ['used_on', 'desc'],
                ['line_number', 'desc'],
            ])
            ->values();

        $transactionIds = $lines
            ->pluck('transaction_id')
            ->filter()
            ->unique()
            ->values();

        $registeredTransactionDetails = $transactionIds->isEmpty()
            ? collect()
            : Transaction::query()
                ->with(['journalEntries.subAccount.account', 'counterparty'])
                ->whereIn('id', $transactionIds)
                ->get()
                ->mapWithKeys(function (Transaction $transaction): array {
                    $debitEntry = $transaction->journalEntries
                        ->firstWhere('type', JournalEntry::TYPE_DEBIT);
                    $subAccount = $debitEntry?->subAccount;

                    if (! $subAccount instanceof SubAccount) {
                        return [$transaction->id => [
                            'account_label' => null,
                            'counterparty_name' => $transaction->counterparty?->name,
                        ]];
                    }

                    $accountName = $subAccount->account?->name;
                    $subName = $subAccount->displayName();
                    $label = $accountName === null || $accountName === $subName
                        ? $subName
                        : $accountName.' / '.$subName;

                    return [$transaction->id => [
                        'account_label' => $label,
                        'counterparty_name' => $transaction->counterparty?->name,
                    ]];
                });

        $plansCollection = $plansWithPlanned ?? collect();
        $suggester = app(CounterpartyAliasSuggester::class);
        $actor = auth()->user();
        $businessUnitCounterparties = auth()->user()->selectedBusinessUnitOrFail()
            ->counterparties()->orderBy('name')->get();

        return $lines
            ->map(function (CreditCardStatementLine $line) use ($registeredTransactionDetails, $activeYearStart, $activeYearEnd, $creditSubAccountId, $plansCollection, $suggester, $actor, $businessUnitCounterparties): array {
                $usedOn = $line->used_on ? CarbonImmutable::parse($line->used_on) : null;
                $isOutOfRange = $usedOn !== null
                    && $activeYearStart !== null
                    && $activeYearEnd !== null
                    && ! $usedOn->betweenIncluded($activeYearStart, $activeYearEnd);

                $isUnreviewed = $line->status === CreditCardStatementLine::STATUS_UNREVIEWED;

                $recurringOptions = $isUnreviewed && ! $isOutOfRange
                    ? $this->buildRecurringOptionsFor($line, $creditSubAccountId, $plansCollection)
                    : ['default' => [], 'extra' => []];

                $counterpartyOptions = $isUnreviewed && ! $isOutOfRange
                    ? $this->buildCounterpartyOptions($line, $suggester, $actor, $businessUnitCounterparties)
                    : null;

                return [
                    'id' => $line->id,
                    'key' => (string) $line->id,
                    'used_on' => $line->used_on?->format('m-d') ?? '-',
                    'description' => $line->description ?: $line->merchant_name ?: __('credit_cards.show.no_description'),
                    'amount' => number_format($line->amount),
                    'status' => $line->status,
                    'status_label' => __('credit_cards.line_statuses.'.$line->status),
                    'is_unreviewed' => $isUnreviewed,
                    'is_registered' => $line->status === CreditCardStatementLine::STATUS_REGISTERED,
                    'registered_account_label' => $line->transaction_id !== null
                        ? ($registeredTransactionDetails[$line->transaction_id]['account_label'] ?? null)
                        : null,
                    'counterparty_name' => $line->transaction_id !== null
                        ? ($registeredTransactionDetails[$line->transaction_id]['counterparty_name'] ?? null)
                        : null,
                    'memo' => $line->memo,
                    'is_out_of_range' => $isOutOfRange,
                    'recurring_options' => $recurringOptions,
                    'counterparty_options' => $counterpartyOptions,
                ];
            })
            ->all();
    }

    /**
     * Suggester::listOptions() を呼んで DTO を返す。source 解決失敗などで例外が
     * 出るケース(データ不整合)は null に落として UI では取引先セクション自体を隠す。
     */
    private function buildCounterpartyOptions(
        CreditCardStatementLine $line,
        CounterpartyAliasSuggester $suggester,
        ?User $actor,
        iterable $businessUnitCounterparties,
    ): ?CreditCardLineCounterpartyOptions {
        if ($actor === null) {
            return null;
        }

        try {
            return $suggester->listOptions($line, $actor, $businessUnitCounterparties);
        } catch (\Throwable) {
            return null;
        }
    }

    /**
     * @return array<int, CarbonImmutable>
     */
    private function yearMonths(?array $activeYear): array
    {
        if (! is_array($activeYear)) {
            return [];
        }

        $months = [];
        $cursor = CarbonImmutable::parse($activeYear['start_date'])->startOfMonth();
        $end = CarbonImmutable::parse($activeYear['end_date'])->startOfMonth();

        while ($cursor->lessThanOrEqualTo($end)) {
            $months[] = $cursor;
            $cursor = $cursor->addMonth();
        }

        return $months;
    }

    /**
     * @return Collection<int, FiscalYear>
     */
    private function fiscalYears(): Collection
    {
        return auth()->user()->selectedBusinessUnitOrFail()
            ->fiscalYears()
            ->orderByDesc('year')
            ->get();
    }

    /**
     * @return Collection<int, array{key: string, label: string, start_date: string, end_date: string, sort_year: int}>
     */
    private function yearOptions(): Collection
    {
        $fiscalYearOptions = $this->fiscalYears()
            ->filter(fn (FiscalYear $fiscalYear): bool => $fiscalYear->start_date !== null && $fiscalYear->end_date !== null)
            ->map(fn (FiscalYear $fiscalYear): array => [
                'key' => 'fiscal-year:'.$fiscalYear->id,
                'label' => $fiscalYear->year.'年度',
                'start_date' => (string) $fiscalYear->start_date,
                'end_date' => (string) $fiscalYear->end_date,
                'sort_year' => $fiscalYear->year,
            ]);

        $coveredStatementYears = $fiscalYearOptions
            ->flatMap(function (array $yearOption): array {
                $years = [];
                $cursor = CarbonImmutable::parse($yearOption['start_date'])->startOfMonth();
                $end = CarbonImmutable::parse($yearOption['end_date'])->startOfMonth();

                while ($cursor->lessThanOrEqualTo($end)) {
                    $years[] = (int) $cursor->format('Y');
                    $cursor = $cursor->addMonth();
                }

                return array_values(array_unique($years));
            })
            ->unique()
            ->values();

        $statementYearOptions = $this->statements()
            ->pluck('statement_year')
            ->unique()
            ->filter(fn (int $statementYear): bool => ! $coveredStatementYears->contains($statementYear))
            ->map(fn (int $statementYear): array => [
                'key' => 'statement-year:'.$statementYear,
                'label' => $statementYear.'年',
                'start_date' => CarbonImmutable::create($statementYear, 1, 1)->toDateString(),
                'end_date' => CarbonImmutable::create($statementYear, 12, 1)->endOfMonth()->toDateString(),
                'sort_year' => $statementYear,
            ]);

        return $fiscalYearOptions
            ->concat($statementYearOptions)
            ->sortByDesc('sort_year')
            ->values();
    }

    private function defaultYearKey(?CreditCardStatement $statement): ?string
    {
        $currentFiscalYear = auth()->user()->selectedBusinessUnitOrFail()->currentFiscalYear;

        return $this->yearOptionForStatement($statement)['key']
            ?? ($currentFiscalYear instanceof FiscalYear ? 'fiscal-year:'.$currentFiscalYear->id : null)
            ?? $this->yearOptions()->first()['key']
            ?? null;
    }

    private function syncActiveStatementForYear(?Collection $statements = null): void
    {
        $statements ??= $this->statements();
        $activeYear = $this->yearOptions()->firstWhere('key', $this->activeYearKey);

        if (! is_array($activeYear)) {
            $this->activeStatementId = $statements->first()?->id;

            return;
        }

        $activeStatement = $statements->firstWhere('id', $this->activeStatementId);

        if ($activeStatement instanceof CreditCardStatement && $this->statementBelongsToYearOption($activeStatement, $activeYear)) {
            return;
        }

        $this->activeStatementId = $statements
            ->first(fn (CreditCardStatement $statement): bool => $this->statementBelongsToYearOption($statement, $activeYear))
            ?->id;
    }

    /**
     * @return array{key: string, label: string, start_date: string, end_date: string, sort_year: int}|null
     */
    private function yearOptionForStatement(?CreditCardStatement $statement): ?array
    {
        if (! $statement instanceof CreditCardStatement) {
            return null;
        }

        return $this->yearOptions()
            ->first(fn (array $yearOption): bool => $this->statementBelongsToYearOption($statement, $yearOption));
    }

    /**
     * @param  array{key: string, label: string, start_date: string, end_date: string, sort_year: int}  $yearOption
     */
    private function statementBelongsToYearOption(CreditCardStatement $statement, array $yearOption): bool
    {
        $statementMonth = CarbonImmutable::create($statement->statement_year, $statement->statement_month, 1)->startOfDay();
        $start = CarbonImmutable::parse($yearOption['start_date'])->startOfDay();
        $end = CarbonImmutable::parse($yearOption['end_date'])->endOfDay();

        return $statementMonth->betweenIncluded($start, $end);
    }

    private function activeLineCount(CreditCardStatement $statement): int
    {
        return $statement->lines
            ->where('is_active', true)
            ->count();
    }
}
