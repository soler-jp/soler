<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use App\Data\TransactionSearchFilters;
use App\Services\BlueReturnInputRegistrar;
use App\Services\BlueReturnPdf\BlueReturnStatementPdfGenerator;
use App\Services\BlueReturnStatementCalculator;
use App\Services\ConsumptionTaxSummaryCalculator;
use App\Services\FiscalYearBalanceCalculator;
use App\Services\FiscalYearCloser;
use App\Services\FiscalYearRolloverDataCalculator;
use App\Services\FiscalYearSummaryCalculator;
use App\Services\OpeningEntryRegistrar;
use App\Services\TransactionRegistrar;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use InvalidArgumentException;

class FiscalYear extends Model implements ResolvesBusinessUnit
{
    use HasFactory;

    private const OPENING_INVENTORY_ACCOUNT_NAME = '期首商品（棚卸高）';

    private const PURCHASE_ACCOUNT_NAME = '仕入金額';

    private const ENDING_INVENTORY_ACCOUNT_NAME = '期末商品（棚卸高）';

    /**
     * 売上原価を構成する損益科目。青色申告決算書と同じく、期首棚卸と期末棚卸も
     * 一般経費ではなくここに含める（期末棚卸は貸方残高となり原価を減額する）。
     */
    private const COST_OF_GOODS_SOLD_ACCOUNT_NAMES = [
        self::OPENING_INVENTORY_ACCOUNT_NAME,
        self::PURCHASE_ACCOUNT_NAME,
        self::ENDING_INVENTORY_ACCOUNT_NAME,
    ];

    private const CASH_BALANCE_ACCOUNT_NAMES = ['現金', '当座預金', '定期預金', 'その他の預金', '普通預金'];

    protected $fillable = [
        'business_unit_id',
        'year',
        'is_active',
        'is_closed',    // 決算済フラグ
        'closed_at',
        'closed_by',
        'rollover_at',
        'is_taxable',   // 課税事業者ならtrue, 免税事業者なfalse
        'is_tax_exclusive',  // 税抜経理ならtrue, 税込経理ならfalse
        'opening_context',
        'start_date',
        'end_date',

    ];

    protected $casts = [
        'is_taxable' => 'boolean',
        'is_tax_exclusive' => 'boolean',
        'is_active' => 'boolean',
        'is_closed' => 'boolean',
        'closed_at' => 'datetime',
        'rollover_at' => 'datetime',
        'closed_by' => 'integer',
        'start_date' => 'date',
        'end_date' => 'date',
    ];

    protected static function booted(): void
    {
        static::deleting(function (FiscalYear $fiscalYear): void {
            $fiscalYear->transactions()->each(function (Transaction $transaction): void {
                $transaction->delete();
            });
        });
    }

    public static function findForDate(BusinessUnit $businessUnit, string|CarbonInterface $date): ?self
    {
        $targetDate = $date instanceof CarbonInterface
            ? $date->toDateString()
            : $date;

        return $businessUnit->fiscalYears()
            ->whereDate('start_date', '<=', $targetDate)
            ->whereDate('end_date', '>=', $targetDate)
            ->first();
    }

    public function businessUnit()
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('businessUnit');

        return $this->businessUnit;
    }

    public function transactions()
    {
        return $this->hasMany(Transaction::class);
    }

    /**
     * @return HasMany<BlueReturnInput, $this>
     */
    public function blueReturnInputs(): HasMany
    {
        return $this->hasMany(BlueReturnInput::class);
    }

    public function journalEntries()
    {
        return $this->hasManyThrough(
            JournalEntry::class,
            Transaction::class
        );
    }

    public function registerTransaction(
        array $transactionData,
        array $journalEntriesData,
        User $actor,
        ?TransactionRegistrar $registrar = null
    ): Transaction {
        $registrar ??= app(TransactionRegistrar::class);

        return $registrar->register($this, $transactionData, $journalEntriesData, $actor);
    }

    public function calculateSummary(): array
    {
        return app(FiscalYearSummaryCalculator::class)->calculate($this);
    }

    public function calculateConsumptionTaxSummary(): array
    {
        return app(ConsumptionTaxSummaryCalculator::class)->calculate($this);
    }

    /**
     * @return array<int, array{
     *     key: string,
     *     type: 'account_type'|'amount',
     *     title: string,
     *     variant: string,
     *     account_type?: string,
     *     account_names?: array<int, string>,
     *     excluded_account_names?: array<int, string>,
     *     modal_header_note?: string,
     *     amount?: int,
     *     note_lines?: array<int, string>,
     *     inventory_adjustment?: array{
     *         opening_inventory: int,
     *         purchases: int,
     *         ending_inventory: int,
     *         cost_of_goods_sold: int
     *     },
     *     breakdowns?: array<int, array{label: string, amount: int}>
     * }>
     */
    public function managementSummaryCards(): array
    {
        $revenueAmount = $this->monthlyAccountTypeSummaryData(Account::TYPE_REVENUE)['total_amount'];
        $expenseAmount = $this->monthlyAccountTypeSummaryData(
            Account::TYPE_EXPENSE,
            excludedAccountNames: self::COST_OF_GOODS_SOLD_ACCOUNT_NAMES,
        )['total_amount'];
        $purchasesAmount = $this->monthlyAccountTypeSummaryData(
            Account::TYPE_EXPENSE,
            [self::PURCHASE_ACCOUNT_NAME],
        )['total_amount'];
        $openingInventoryAmount = $this->monthlyAccountTypeSummaryData(
            Account::TYPE_EXPENSE,
            [self::OPENING_INVENTORY_ACCOUNT_NAME],
        )['total_amount'];
        // 期末棚卸は貸方残高で monthlyAccountTypeSummaries が負値を返すので、
        // 表示上は符号反転して「差し引く金額」として扱う。
        $endingInventoryAmount = -$this->monthlyAccountTypeSummaryData(
            Account::TYPE_EXPENSE,
            [self::ENDING_INVENTORY_ACCOUNT_NAME],
        )['total_amount'];
        $costOfGoodsSoldAmount = $openingInventoryAmount + $purchasesAmount - $endingInventoryAmount;
        $cashBalanceAmount = $this->cashBalanceAmount();

        $cards = [
            $this->managementAccountTypeCard('revenue', '売上', Account::TYPE_REVENUE),
            $this->managementAccountTypeCard(
                'expense',
                '経費',
                Account::TYPE_EXPENSE,
                excludedAccountNames: self::COST_OF_GOODS_SOLD_ACCOUNT_NAMES,
            ),
        ];

        $hasInventoryActivity = $purchasesAmount !== 0
            || $openingInventoryAmount !== 0
            || $endingInventoryAmount !== 0;

        if (! $hasInventoryActivity) {
            $cards[] = [
                'key' => 'profit',
                'type' => 'amount',
                'title' => '利益',
                'variant' => 'profit',
                'amount' => $revenueAmount - $expenseAmount,
                'note_lines' => [],
            ];
            $cards[] = $this->managementAmountCard(
                'cash_balance',
                '現金・預金',
                $cashBalanceAmount,
                'cash_balance',
                breakdowns: $this->cashBalanceBreakdowns(),
            );

            return $cards;
        }

        $purchaseCard = $this->managementAccountTypeCard(
            'purchase',
            '仕入れ',
            Account::TYPE_EXPENSE,
            accountNames: [self::PURCHASE_ACCOUNT_NAME],
            variant: 'purchase',
        );
        $purchaseCard['note_lines'] = $this->buildPurchaseCardNoteLines(
            $openingInventoryAmount,
            $purchasesAmount,
            $endingInventoryAmount,
            $costOfGoodsSoldAmount,
        );
        $purchaseCard['inventory_adjustment'] = [
            'opening_inventory' => $openingInventoryAmount,
            'purchases' => $purchasesAmount,
            'ending_inventory' => $endingInventoryAmount,
            'cost_of_goods_sold' => $costOfGoodsSoldAmount,
        ];
        // モーダルの月別表示は仕入金額のままにし、棚卸の文脈は
        // 集計に混ぜず冒頭の説明文で伝える。
        $purchaseCard['modal_header_note'] = $this->buildPurchaseModalHeaderNote(
            $openingInventoryAmount,
            $endingInventoryAmount,
        );
        $cards[] = $purchaseCard;

        $cards[] = [
            'key' => 'current_difference',
            'type' => 'amount',
            'title' => '今の差し引き',
            'variant' => 'current_difference',
            'amount' => $revenueAmount - $expenseAmount - $costOfGoodsSoldAmount,
            'note_lines' => [
                sprintf(
                    '売上から、記録済みの経費と仕入(%s円)を引いた金額です。',
                    number_format($costOfGoodsSoldAmount),
                ),
                '年末に在庫を入力すると、最終的な利益は変わることがあります。',
            ],
        ];
        $cards[] = $this->managementAmountCard(
            'cash_balance',
            '現金・預金',
            $cashBalanceAmount,
            'cash_balance',
            breakdowns: $this->cashBalanceBreakdowns(),
        );

        return $cards;
    }

    private function buildPurchaseModalHeaderNote(
        int $openingInventoryAmount,
        int $endingInventoryAmount,
    ): string {
        if ($openingInventoryAmount === 0 && $endingInventoryAmount === 0) {
            return '';
        }

        if ($openingInventoryAmount !== 0 && $endingInventoryAmount !== 0) {
            return sprintf(
                '前期から %s 円分の在庫が繰り越されていて、期末には %s 円分が残っています。',
                number_format($openingInventoryAmount),
                number_format($endingInventoryAmount),
            );
        }

        if ($openingInventoryAmount !== 0) {
            return sprintf(
                '前期から %s 円分の在庫が繰り越されています。',
                number_format($openingInventoryAmount),
            );
        }

        return sprintf(
            '期末には %s 円分の在庫が残っています。',
            number_format($endingInventoryAmount),
        );
    }

    /**
     * @return array<int, string>
     */
    private function buildPurchaseCardNoteLines(
        int $openingInventoryAmount,
        int $purchasesAmount,
        int $endingInventoryAmount,
        int $costOfGoodsSoldAmount,
    ): array {
        $lines = [];

        if ($openingInventoryAmount !== 0) {
            $lines[] = sprintf(
                '前年から繰り越した在庫 %s 円を加算します。',
                number_format($openingInventoryAmount),
            );
        }

        if ($endingInventoryAmount !== 0) {
            $lines[] = sprintf(
                'ただし、期末に残っている %s 円分を差し引いて、%s 円を経費として計上します。',
                number_format($endingInventoryAmount),
                number_format($costOfGoodsSoldAmount),
            );
        } elseif ($openingInventoryAmount !== 0) {
            $lines[] = sprintf(
                '%s 円を経費として計上します。',
                number_format($costOfGoodsSoldAmount),
            );
        }

        return $lines;
    }

    /**
     * @param  array<int, string>  $accountNames
     * @param  array<int, string>  $excludedAccountNames
     * @return array{months: array<int, array{year_month: string, label: string, amount: int}>, total_amount: int}
     */
    public function monthlyAccountTypeSummaryData(
        string $accountType,
        array $accountNames = [],
        array $excludedAccountNames = [],
    ): array {
        $months = $this->monthlyAccountTypeSummaries($accountType, $accountNames, $excludedAccountNames);

        return [
            'months' => $months,
            'total_amount' => collect($months)->sum('amount'),
        ];
    }

    /**
     * @param  array<int, string>  $accountNames
     * @param  array<int, string>  $excludedAccountNames
     * @return array{
     *     key: string,
     *     type: 'account_type',
     *     title: string,
     *     variant: string,
     *     account_type: string,
     *     account_names: array<int, string>,
     *     excluded_account_names: array<int, string>
     * }
     */
    private function managementAccountTypeCard(
        string $key,
        string $title,
        string $accountType,
        array $accountNames = [],
        array $excludedAccountNames = [],
        ?string $variant = null,
    ): array {
        return [
            'key' => $key,
            'type' => 'account_type',
            'title' => $title,
            'variant' => $variant ?? $accountType,
            'account_type' => $accountType,
            'account_names' => $accountNames,
            'excluded_account_names' => $excludedAccountNames,
        ];
    }

    /**
     * @param  array<int, string>  $noteLines
     * @return array{
     *     key: string,
     *     type: 'amount',
     *     title: string,
     *     variant: string,
     *     amount: int,
     *     note_lines: array<int, string>,
     *     breakdowns: array<int, array{label: string, amount: int}>
     * }
     */
    private function managementAmountCard(
        string $key,
        string $title,
        int $amount,
        string $variant,
        array $noteLines = [],
        array $breakdowns = [],
    ): array {
        return [
            'key' => $key,
            'type' => 'amount',
            'title' => $title,
            'variant' => $variant,
            'amount' => $amount,
            'note_lines' => $noteLines,
            'breakdowns' => $breakdowns,
        ];
    }

    private function cashBalanceAmount(): int
    {
        return (int) collect($this->cashBalanceBreakdowns())->sum('amount');
    }

    /**
     * @return array<int, array{label: string, amount: int}>
     */
    private function cashBalanceBreakdowns(): array
    {
        $assetAccounts = app(FiscalYearBalanceCalculator::class)->calculate($this)[Account::TYPE_ASSET]['accounts'];

        return collect($assetAccounts)
            ->filter(fn (array $account): bool => in_array($account['account_name'], self::CASH_BALANCE_ACCOUNT_NAMES, true))
            ->flatMap(function (array $account): array {
                return collect($account['sub_accounts'])
                    ->map(fn (array $subAccount): array => [
                        'label' => $subAccount['sub_account_name'],
                        'amount' => $subAccount['balance'],
                    ])
                    ->all();
            })
            ->filter(fn (array $breakdown): bool => $breakdown['amount'] !== 0)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $accountNames
     * @param  array<int, string>  $excludedAccountNames
     * @return array<int, array{year_month: string, label: string, amount: int}>
     */
    public function monthlyAccountTypeSummaries(
        string $accountType,
        array $accountNames = [],
        array $excludedAccountNames = [],
    ): array {
        $normalizedAccountType = $this->normalizeMonthlyAccountType($accountType);
        [$primaryType, $reverseType] = $this->monthlyEntryTypesFor($normalizedAccountType);

        return JournalEntry::query()
            ->with(['transaction:id,date,fiscal_year_id'])
            ->whereHas('transaction', function (Builder $query): void {
                $query
                    ->whereBelongsTo($this)
                    ->where('is_active', true)
                    ->where('is_planned', false);
            })
            ->whereHas('subAccount.account', fn (Builder $query) => $this->applyMonthlyAccountTypeFilters(
                $query,
                $normalizedAccountType,
                $accountNames,
                $excludedAccountNames,
            ))
            ->get(['transaction_id', 'type', 'net_amount', 'tax_amount'])
            ->groupBy(fn (JournalEntry $entry): string => $entry->transaction->date->format('Y-m'))
            ->map(function (Collection $entries, string $yearMonth) use ($primaryType, $reverseType): array {
                $positiveAmount = $entries
                    ->where('type', $primaryType)
                    ->sum(fn (JournalEntry $entry): int => $entry->gross_amount);
                $negativeAmount = $entries
                    ->where('type', $reverseType)
                    ->sum(fn (JournalEntry $entry): int => $entry->gross_amount);
                $amount = $positiveAmount - $negativeAmount;

                return [
                    'year_month' => $yearMonth,
                    'label' => CarbonImmutable::createFromFormat('!Y-m', $yearMonth)->isoFormat('YYYY年M月'),
                    'amount' => $amount,
                ];
            })
            ->filter(fn (array $month): bool => $month['amount'] !== 0)
            ->sortBy('year_month')
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $accountNames
     * @param  array<int, string>  $excludedAccountNames
     * @return array<int, array{
     *     id: int,
     *     date: string,
     *     amount: int,
     *     payment_amount: int,
     *     description: string,
     *     allocation_note: string,
     *     debit_label: string,
     *     debit_badge_class: string,
     *     credit_label: string,
     *     credit_badge_class: string,
     *     tax_type_label: string,
     *     tax_type_badge_class: string,
     *     counterparty_name: string,
     *     is_single_pair: bool
     * }>
     */
    public function monthlyAccountTypeTransactions(
        string $accountType,
        string $yearMonth,
        array $accountNames = [],
        array $excludedAccountNames = [],
    ): array {
        $normalizedAccountType = $this->normalizeMonthlyAccountType($accountType);
        [$primaryType, $reverseType] = $this->monthlyEntryTypesFor($normalizedAccountType);
        $monthStart = CarbonImmutable::createFromFormat('Y-m', $yearMonth)->startOfMonth();
        $monthEnd = $monthStart->endOfMonth();

        return Transaction::query()
            ->with([
                'counterparty:id,name',
                'journalEntries.subAccount.account:id,name,type',
            ])
            ->whereBelongsTo($this)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->whereBetween('date', [$monthStart->toDateString(), $monthEnd->toDateString()])
            ->whereHas('journalEntries.subAccount.account', fn (Builder $query) => $this->applyMonthlyAccountTypeFilters(
                $query,
                $normalizedAccountType,
                $accountNames,
                $excludedAccountNames,
            ))
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->map(function (Transaction $transaction) use (
                $normalizedAccountType,
                $primaryType,
                $reverseType,
                $accountNames
            ): array {
                $relevantPositiveEntries = $transaction->journalEntries->filter(
                    fn (JournalEntry $entry): bool => $entry->type === $primaryType
                        && $entry->subAccount->account->type === $normalizedAccountType
                        && $this->matchesMonthlyAccountNames($entry->subAccount->account->name, $accountNames)
                );
                $relevantNegativeEntries = $transaction->journalEntries->filter(
                    fn (JournalEntry $entry): bool => $entry->type === $reverseType
                        && $entry->subAccount->account->type === $normalizedAccountType
                        && $this->matchesMonthlyAccountNames($entry->subAccount->account->name, $accountNames)
                );
                $representativeEntries = $relevantPositiveEntries->isNotEmpty()
                    ? $relevantPositiveEntries
                    : $relevantNegativeEntries;
                $paymentAmount = (int) $transaction->journalEntries
                    ->where('type', JournalEntry::TYPE_CREDIT)
                    ->sum(fn (JournalEntry $entry): int => $entry->gross_amount);
                $displayAmount = $this->monthlyDisplayAmount($transaction, $normalizedAccountType);
                $debitLabel = $this->monthlyDebitLabel($transaction, $normalizedAccountType);
                $creditLabel = $this->monthlyEntryLabels($transaction->journalEntries->where('type', JournalEntry::TYPE_CREDIT));

                return [
                    'id' => $transaction->id,
                    'date' => $transaction->date->format('Y-m-d'),
                    'amount' => $displayAmount,
                    'payment_amount' => $paymentAmount,
                    'description' => $this->monthlyTransactionDescription($transaction),
                    'allocation_note' => $this->monthlyAllocationNote(
                        $normalizedAccountType,
                        $paymentAmount,
                        $transaction->business_ratio,
                    ),
                    'debit_label' => $debitLabel,
                    'debit_badge_class' => $this->monthlyBadgeClassForAccount($debitLabel),
                    'credit_label' => $creditLabel,
                    'credit_badge_class' => $this->monthlyBadgeClassForAccount($creditLabel),
                    'tax_type_label' => $this->monthlyTaxTypeLabel($representativeEntries),
                    'tax_type_badge_class' => $this->monthlyTaxTypeBadgeClass($representativeEntries),
                    'counterparty_name' => $transaction->counterparty?->name ?? '',
                    'is_single_pair' => $transaction->is_single_pair,
                ];
            })
            ->filter(fn (array $transaction): bool => $transaction['amount'] !== 0)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $accountNames
     * @param  array<int, string>  $excludedAccountNames
     * @return array<int, array{
     *     year_month: string,
     *     label: string,
     *     amount: int,
     *     transactions: array<int, array{
     *         id: int,
     *         date: string,
     *         amount: int,
     *         payment_amount: int,
     *         description: string,
     *         allocation_note: string,
     *         debit_label: string,
     *         debit_badge_class: string,
     *         credit_label: string,
     *         credit_badge_class: string,
     *         tax_type_label: string,
     *         tax_type_badge_class: string,
     *         counterparty_name: string
     *     }>
     * }>
     */
    public function monthlyAccountTypeTransactionGroups(
        string $accountType,
        array $accountNames = [],
        array $excludedAccountNames = [],
    ): array {
        return collect($this->monthlyAccountTypeSummaries($accountType, $accountNames, $excludedAccountNames))
            ->map(fn (array $month): array => [
                ...$month,
                'transactions' => $this->monthlyAccountTypeTransactions(
                    $accountType,
                    $month['year_month'],
                    $accountNames,
                    $excludedAccountNames,
                ),
            ])
            ->all();
    }

    /**
     * @param  array<int, string>  $accountNames
     * @param  array<int, string>  $excludedAccountNames
     * @return array<int, array{
     *     id: int,
     *     date: string,
     *     amount: int,
     *     payment_amount: int,
     *     description: string,
     *     allocation_note: string,
     *     debit_label: string,
     *     debit_badge_class: string,
     *     credit_label: string,
     *     credit_badge_class: string,
     *     tax_type_label: string,
     *     tax_type_badge_class: string,
     *     counterparty_name: string,
     *     is_single_pair: bool
     * }>
     */
    public function accountTypeTransactions(
        string $accountType,
        array $accountNames = [],
        array $excludedAccountNames = [],
    ): array {
        $normalizedAccountType = $this->normalizeMonthlyAccountType($accountType);
        [$primaryType, $reverseType] = $this->monthlyEntryTypesFor($normalizedAccountType);

        return Transaction::query()
            ->with([
                'counterparty:id,name',
                'journalEntries.subAccount.account:id,name,type',
            ])
            ->whereBelongsTo($this)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->whereHas('journalEntries.subAccount.account', fn (Builder $query) => $this->applyMonthlyAccountTypeFilters(
                $query,
                $normalizedAccountType,
                $accountNames,
                $excludedAccountNames,
            ))
            ->orderBy('date')
            ->orderBy('id')
            ->get()
            ->map(function (Transaction $transaction) use (
                $normalizedAccountType,
                $primaryType,
                $reverseType,
                $accountNames
            ): array {
                $relevantPositiveEntries = $transaction->journalEntries->filter(
                    fn (JournalEntry $entry): bool => $entry->type === $primaryType
                        && $entry->subAccount->account->type === $normalizedAccountType
                        && $this->matchesMonthlyAccountNames($entry->subAccount->account->name, $accountNames)
                );
                $relevantNegativeEntries = $transaction->journalEntries->filter(
                    fn (JournalEntry $entry): bool => $entry->type === $reverseType
                        && $entry->subAccount->account->type === $normalizedAccountType
                        && $this->matchesMonthlyAccountNames($entry->subAccount->account->name, $accountNames)
                );
                $representativeEntries = $relevantPositiveEntries->isNotEmpty()
                    ? $relevantPositiveEntries
                    : $relevantNegativeEntries;
                $paymentAmount = (int) $transaction->journalEntries
                    ->where('type', JournalEntry::TYPE_CREDIT)
                    ->sum(fn (JournalEntry $entry): int => $entry->gross_amount);
                $displayAmount = $this->monthlyDisplayAmount($transaction, $normalizedAccountType);
                $debitLabel = $this->monthlyDebitLabel($transaction, $normalizedAccountType);
                $creditLabel = $this->monthlyEntryLabels($transaction->journalEntries->where('type', JournalEntry::TYPE_CREDIT));

                return [
                    'id' => $transaction->id,
                    'date' => $transaction->date->format('Y-m-d'),
                    'amount' => $displayAmount,
                    'payment_amount' => $paymentAmount,
                    'description' => $this->monthlyTransactionDescription($transaction),
                    'allocation_note' => $this->monthlyAllocationNote(
                        $normalizedAccountType,
                        $paymentAmount,
                        $transaction->business_ratio,
                    ),
                    'debit_label' => $debitLabel,
                    'debit_badge_class' => $this->monthlyBadgeClassForAccount($debitLabel),
                    'credit_label' => $creditLabel,
                    'credit_badge_class' => $this->monthlyBadgeClassForAccount($creditLabel),
                    'tax_type_label' => $this->monthlyTaxTypeLabel($representativeEntries),
                    'tax_type_badge_class' => $this->monthlyTaxTypeBadgeClass($representativeEntries),
                    'counterparty_name' => $transaction->counterparty?->name ?? '',
                    'is_single_pair' => $transaction->is_single_pair,
                ];
            })
            ->filter(fn (array $transaction): bool => $transaction['amount'] !== 0)
            ->values()
            ->all();
    }

    /**
     * @param  array<int, string>  $accountNames
     * @return array<string, int>
     */
    public function transactionCountByAccountNames(
        string $accountType,
        array $accountNames,
    ): array {
        if ($accountNames === []) {
            return [];
        }

        $normalizedAccountType = $this->normalizeMonthlyAccountType($accountType);
        [$primaryType] = $this->monthlyEntryTypesFor($normalizedAccountType);

        return Transaction::query()
            ->with(['journalEntries.subAccount.account:id,name,type'])
            ->whereBelongsTo($this)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->whereHas('journalEntries.subAccount.account', fn (Builder $query) => $this->applyMonthlyAccountTypeFilters(
                $query,
                $normalizedAccountType,
                $accountNames,
            ))
            ->get()
            ->flatMap(function (Transaction $transaction) use ($normalizedAccountType, $primaryType, $accountNames): Collection {
                return $transaction->journalEntries
                    ->filter(
                        fn (JournalEntry $entry): bool => $entry->type === $primaryType
                            && $entry->subAccount->account->type === $normalizedAccountType
                            && in_array($entry->subAccount->account->name, $accountNames, true)
                    )
                    ->map(fn (JournalEntry $entry): string => $entry->subAccount->account->name)
                    ->unique()
                    ->values();
            })
            ->countBy()
            ->map(fn (int $count): int => $count)
            ->all();
    }

    /**
     * @return array<int, array{
     *     year_month: string,
     *     label: string,
     *     amount: int,
     *     transactions: array<int, array{
     *         id: int,
     *         date: string,
     *         amount: int,
     *         payment_amount: int,
     *         description: string,
     *         allocation_note: string,
     *         debit_label: string,
     *         debit_badge_class: string,
     *         credit_label: string,
     *         credit_badge_class: string,
     *         tax_type_label: string,
     *         tax_type_badge_class: string,
     *         counterparty_name: string,
     *         is_single_pair: bool
     *     }>
     * }>
     */
    public function monthlyOtherTransactionGroups(): array
    {
        $transactions = $this->loadOtherTransactions();

        return $transactions
            ->groupBy(fn (Transaction $transaction): string => $transaction->date->format('Y-m'))
            ->map(fn (Collection $group, string $yearMonth): array => [
                'year_month' => $yearMonth,
                'label' => CarbonImmutable::createFromFormat('!Y-m', $yearMonth)->isoFormat('YYYY年M月'),
                'amount' => (int) $group->sum(fn (Transaction $transaction): int => $this->otherTransactionAmount($transaction)),
                'transactions' => $group
                    ->map(fn (Transaction $transaction): array => $this->buildOtherTransactionRow($transaction))
                    ->values()
                    ->all(),
            ])
            ->sortBy('year_month')
            ->values()
            ->all();
    }

    /**
     * @return array<int, array{
     *     id: int,
     *     date: string,
     *     amount: int,
     *     payment_amount: int,
     *     description: string,
     *     allocation_note: string,
     *     debit_label: string,
     *     debit_badge_class: string,
     *     credit_label: string,
     *     credit_badge_class: string,
     *     tax_type_label: string,
     *     tax_type_badge_class: string,
     *     counterparty_name: string,
     *     is_single_pair: bool
     * }>
     */
    public function otherTransactions(): array
    {
        return $this->loadOtherTransactions()
            ->map(fn (Transaction $transaction): array => $this->buildOtherTransactionRow($transaction))
            ->values()
            ->all();
    }

    /**
     * @return Collection<int, Transaction>
     */
    private function loadOtherTransactions(): Collection
    {
        return Transaction::query()
            ->with([
                'counterparty:id,name',
                'journalEntries.subAccount.account:id,name,type',
            ])
            ->whereBelongsTo($this)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->whereDoesntHave('journalEntries.subAccount.account', fn (Builder $query) => $query
                ->whereIn('type', [Account::TYPE_REVENUE, Account::TYPE_EXPENSE]))
            ->orderBy('date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @return array{
     *     id: int,
     *     date: string,
     *     amount: int,
     *     payment_amount: int,
     *     description: string,
     *     allocation_note: string,
     *     debit_label: string,
     *     debit_badge_class: string,
     *     credit_label: string,
     *     credit_badge_class: string,
     *     tax_type_label: string,
     *     tax_type_badge_class: string,
     *     counterparty_name: string,
     *     is_single_pair: bool
     * }
     */
    private function buildOtherTransactionRow(Transaction $transaction): array
    {
        $amount = $this->otherTransactionAmount($transaction);
        $debitLabel = $this->monthlyEntryLabels($transaction->journalEntries->where('type', JournalEntry::TYPE_DEBIT));
        $creditLabel = $this->monthlyEntryLabels($transaction->journalEntries->where('type', JournalEntry::TYPE_CREDIT));

        return [
            'id' => $transaction->id,
            'date' => $transaction->date->format('Y-m-d'),
            'amount' => $amount,
            'payment_amount' => $amount,
            'description' => $this->monthlyTransactionDescription($transaction),
            'allocation_note' => '',
            'debit_label' => $debitLabel,
            'debit_badge_class' => $this->monthlyBadgeClassForAccount($debitLabel),
            'credit_label' => $creditLabel,
            'credit_badge_class' => $this->monthlyBadgeClassForAccount($creditLabel),
            'tax_type_label' => $this->monthlyTaxTypeLabel($transaction->journalEntries),
            'tax_type_badge_class' => $this->monthlyTaxTypeBadgeClass($transaction->journalEntries),
            'counterparty_name' => $transaction->counterparty?->name ?? '',
            'is_single_pair' => $transaction->is_single_pair && $this->transactionAccountsWithinAllowList(
                $transaction,
                $this->businessUnit->allowedTransferAccountNames(),
            ),
        ];
    }

    /**
     * @param  list<string>  $allowedAccountNames
     */
    private function transactionAccountsWithinAllowList(Transaction $transaction, array $allowedAccountNames): bool
    {
        return $transaction->journalEntries->every(
            fn (JournalEntry $entry): bool => in_array(
                $entry->subAccount->account->name,
                $allowedAccountNames,
                true,
            ) && $entry->subAccount->visibility !== SubAccount::VISIBILITY_HIDDEN,
        );
    }

    private function otherTransactionAmount(Transaction $transaction): int
    {
        return (int) $transaction->journalEntries
            ->where('type', JournalEntry::TYPE_CREDIT)
            ->sum(fn (JournalEntry $entry): int => $entry->gross_amount);
    }

    public function searchTransactionsForJournal(TransactionSearchFilters $filters): LengthAwarePaginator
    {
        $query = $this->transactionJournalQuery($filters)
            ->with([
                'counterparty:id,name',
                'journalEntries.subAccount.account:id,name,type',
            ])
            ->selectSub($this->transactionJournalCounterpartyNameSubquery(), 'counterparty_name_for_sort');

        $this->applyTransactionJournalSorting($query, $filters);

        return $query->paginate($filters->perPage);
    }

    /**
     * @return array<string, int>
     */
    public function transactionJournalAccountNameCounts(string $type): array
    {
        if (! in_array($type, JournalEntry::TYPES, true)) {
            throw new InvalidArgumentException('Unsupported journal entry type.');
        }

        return DB::table('transactions')
            ->join('journal_entries', 'journal_entries.transaction_id', '=', 'transactions.id')
            ->join('sub_accounts', 'sub_accounts.id', '=', 'journal_entries.sub_account_id')
            ->join('accounts', 'accounts.id', '=', 'sub_accounts.account_id')
            ->where('transactions.fiscal_year_id', $this->id)
            ->where('transactions.is_active', true)
            ->where('transactions.is_planned', false)
            ->where('journal_entries.type', $type)
            ->groupBy('accounts.id', 'accounts.name')
            ->orderBy('accounts.id')
            ->selectRaw('accounts.name, COUNT(DISTINCT transactions.id) as transaction_count')
            ->pluck('transaction_count', 'accounts.name')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    /**
     * @return array<string, int>
     */
    public function transactionJournalAvailableAccountNameCounts(
        string $type,
        TransactionSearchFilters $filters,
    ): array {
        if (! in_array($type, JournalEntry::TYPES, true)) {
            throw new InvalidArgumentException('Unsupported journal entry type.');
        }

        $filteredTransactionIds = $this->transactionJournalQuery($filters)
            ->select('transactions.id');

        return DB::query()
            ->fromSub($filteredTransactionIds, 'filtered_transactions')
            ->join('journal_entries', 'journal_entries.transaction_id', '=', 'filtered_transactions.id')
            ->join('sub_accounts', 'sub_accounts.id', '=', 'journal_entries.sub_account_id')
            ->join('accounts', 'accounts.id', '=', 'sub_accounts.account_id')
            ->where('journal_entries.type', $type)
            ->groupBy('accounts.id', 'accounts.name')
            ->orderBy('accounts.id')
            ->selectRaw('accounts.name, COUNT(DISTINCT filtered_transactions.id) as transaction_count')
            ->pluck('transaction_count', 'accounts.name')
            ->map(fn (mixed $count): int => (int) $count)
            ->all();
    }

    private function transactionJournalAmountSubquery(): Builder
    {
        return JournalEntry::query()
            ->selectRaw('COALESCE(SUM(net_amount), 0)')
            ->whereColumn('transaction_id', 'transactions.id')
            ->where('type', JournalEntry::TYPE_CREDIT);
    }

    private function transactionJournalQuery(TransactionSearchFilters $filters): Builder
    {
        $amountSubquery = $this->transactionJournalAmountSubquery();

        $query = Transaction::query()
            ->select('transactions.*')
            ->whereBelongsTo($this)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->selectSub(clone $amountSubquery, 'total_amount_for_search');

        $this->applyTransactionJournalAccountNameFilter(
            $query,
            JournalEntry::TYPE_DEBIT,
            $filters->debitAccountNames,
        );
        $this->applyTransactionJournalAccountNameFilter(
            $query,
            JournalEntry::TYPE_CREDIT,
            $filters->creditAccountNames,
        );

        if ($filters->keyword !== '') {
            $keyword = $filters->keyword;

            $query->where(function (Builder $query) use ($keyword): void {
                $query
                    ->where('description', 'like', "%{$keyword}%")
                    ->orWhereHas('counterparty', fn (Builder $counterpartyQuery): Builder => $counterpartyQuery
                        ->where('name', 'like', "%{$keyword}%"))
                    ->orWhereHas('journalEntries.subAccount.account', fn (Builder $accountQuery): Builder => $accountQuery
                        ->where('name', 'like', "%{$keyword}%"))
                    ->orWhereHas('journalEntries.subAccount', fn (Builder $subAccountQuery): Builder => $subAccountQuery
                        ->where('name', 'like', "%{$keyword}%"));
            });
        }

        if ($filters->months !== []) {
            $query->where(function (Builder $query) use ($filters): void {
                foreach ($filters->months as $month) {
                    $query->orWhereMonth('date', $month);
                }
            });
        }

        if ($filters->exactAmount !== null) {
            $query->where(clone $amountSubquery, '=', $filters->exactAmount);
        } else {
            if ($filters->minAmount !== null) {
                $query->where(clone $amountSubquery, '>=', $filters->minAmount);
            }

            if ($filters->maxAmount !== null) {
                $query->where(clone $amountSubquery, '<=', $filters->maxAmount);
            }
        }

        return $query;
    }

    private function transactionJournalCounterpartyNameSubquery(): Builder
    {
        return Counterparty::query()
            ->select('name')
            ->whereColumn('counterparties.id', 'transactions.counterparty_id')
            ->limit(1);
    }

    private function applyTransactionJournalSorting(
        Builder $query,
        TransactionSearchFilters $filters,
    ): void {
        $direction = $filters->sortDirection;

        match ($filters->sortBy) {
            'entry_number' => $query->orderBy('entry_number', $direction),
            'amount' => $query->orderBy('total_amount_for_search', $direction),
            'description' => $query->orderByRaw(
                'COALESCE(description, ?) '.$direction,
                ['']
            ),
            'counterparty' => $query->orderByRaw(
                'COALESCE(counterparty_name_for_sort, ?) '.$direction,
                ['']
            ),
            default => $query->orderBy('date', $direction),
        };

        if ($filters->sortBy !== 'date') {
            $query->orderBy('date', 'asc');
        }

        $query->orderBy('id', $direction);
    }

    private function monthlyDisplayAmount(Transaction $transaction, string $accountType): int
    {
        [$primaryType, $reverseType] = $this->monthlyEntryTypesFor($accountType);
        $relevantEntries = $transaction->journalEntries->filter(
            fn (JournalEntry $entry): bool => $entry->subAccount->account->type === $accountType
        );
        $positiveAmount = $relevantEntries
            ->where('type', $primaryType)
            ->sum(fn (JournalEntry $entry): int => $entry->gross_amount);
        $negativeAmount = $relevantEntries
            ->where('type', $reverseType)
            ->sum(fn (JournalEntry $entry): int => $entry->gross_amount);

        return $positiveAmount - $negativeAmount;
    }

    private function monthlyTransactionDescription(Transaction $transaction): string
    {
        return trim((string) ($transaction->description ?? ''));
    }

    private function monthlyAllocationNote(
        string $accountType,
        int $paymentAmount,
        ?int $businessRatio,
    ): string {
        if ($accountType !== Account::TYPE_EXPENSE || $businessRatio === null || $businessRatio >= 100) {
            return '';
        }

        return sprintf(
            '支払い%s円の%d％分',
            number_format($paymentAmount),
            $businessRatio,
        );
    }

    private function normalizeMonthlyAccountType(string $accountType): string
    {
        if (! in_array($accountType, [Account::TYPE_REVENUE, Account::TYPE_EXPENSE], true)) {
            throw new InvalidArgumentException('Unsupported account type.');
        }

        return $accountType;
    }

    /**
     * @param  array<int, string>  $accountNames
     */
    private function applyTransactionJournalAccountNameFilter(
        Builder $query,
        string $type,
        array $accountNames,
    ): void {
        if ($accountNames === []) {
            return;
        }

        $query->whereHas('journalEntries', function (Builder $journalEntryQuery) use ($type, $accountNames): void {
            $journalEntryQuery
                ->where('type', $type)
                ->whereHas('subAccount.account', fn (Builder $accountQuery): Builder => $accountQuery
                    ->whereIn('name', $accountNames));
        });
    }

    /**
     * @return array{0: string, 1: string}
     */
    private function monthlyEntryTypesFor(string $accountType): array
    {
        if ($accountType === Account::TYPE_REVENUE) {
            return [JournalEntry::TYPE_CREDIT, JournalEntry::TYPE_DEBIT];
        }

        return [JournalEntry::TYPE_DEBIT, JournalEntry::TYPE_CREDIT];
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     */
    private function monthlyEntryLabels(Collection $entries): string
    {
        $labels = $entries
            ->filter(function (JournalEntry $entry): bool {
                return $entry->subAccount->name !== BusinessUnit::HOUSEHOLD_ALLOCATION_SUB_ACCOUNT_NAME;
            })
            ->map(fn (JournalEntry $entry): string => $entry->subAccount->name)
            ->unique()
            ->values();

        if ($labels->isEmpty()) {
            return '-';
        }

        return $labels->implode(' / ');
    }

    private function monthlyDebitLabel(Transaction $transaction, string $accountType): string
    {
        $debitEntries = $transaction->journalEntries->where('type', JournalEntry::TYPE_DEBIT);

        if ($accountType === Account::TYPE_EXPENSE) {
            $label = $this->monthlyEntryLabels($debitEntries);

            if ($label !== '-') {
                return $label;
            }
        }

        return $this->monthlyEntryLabels($debitEntries);
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     */
    private function monthlyTaxTypeLabel(Collection $entries): string
    {
        $labels = $entries
            ->pluck('tax_type')
            ->filter()
            ->unique()
            ->map(fn (string $taxType): string => match ($taxType) {
                JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
                JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
                JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10 => '10%',
                JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
                JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8 => '8%',
                JournalEntry::TAX_TYPE_EXEMPT => '非課税',
                JournalEntry::TAX_TYPE_OUT_OF_SCOPE => '不課税',
                JournalEntry::TAX_TYPE_ZERO_RATED => '免税',
                default => $taxType,
            })
            ->values();

        if ($labels->isEmpty()) {
            return '-';
        }

        return $labels->implode(' / ');
    }

    /**
     * @param  Collection<int, JournalEntry>  $entries
     */
    private function monthlyTaxTypeBadgeClass(Collection $entries): string
    {
        return match ($this->monthlyTaxTypeLabel($entries)) {
            '10%' => 'border-rose-200 bg-rose-50 text-rose-700',
            '8%' => 'border-amber-200 bg-amber-50 text-amber-700',
            '非課税' => 'border-slate-200 bg-slate-50 text-slate-700',
            '不課税' => 'border-emerald-200 bg-emerald-50 text-emerald-700',
            default => 'border-gray-200 bg-gray-50 text-gray-700',
        };
    }

    private function monthlyBadgeClassForAccount(string $label): string
    {
        $styles = [
            'border-sky-200 bg-sky-50 text-sky-700',
            'border-blue-200 bg-blue-50 text-blue-700',
            'border-cyan-200 bg-cyan-50 text-cyan-700',
            'border-indigo-200 bg-indigo-50 text-indigo-700',
            'border-violet-200 bg-violet-50 text-violet-700',
            'border-emerald-200 bg-emerald-50 text-emerald-700',
            'border-rose-200 bg-rose-50 text-rose-700',
            'border-amber-200 bg-amber-50 text-amber-700',
        ];

        return $styles[abs(crc32($label)) % count($styles)];
    }

    /**
     * @param  array<int, string>  $accountNames
     * @param  array<int, string>  $excludedAccountNames
     */
    private function applyMonthlyAccountTypeFilters(
        Builder $query,
        string $accountType,
        array $accountNames,
        array $excludedAccountNames = [],
    ): Builder {
        return $query
            ->where('type', $accountType)
            ->when($accountNames !== [], fn (Builder $builder) => $builder->whereIn('name', $accountNames))
            ->when($excludedAccountNames !== [], fn (Builder $builder) => $builder->whereNotIn('name', $excludedAccountNames));
    }

    /**
     * @param  array<int, string>  $accountNames
     */
    private function matchesMonthlyAccountNames(string $accountName, array $accountNames): bool
    {
        if ($accountNames === []) {
            return true;
        }

        return in_array($accountName, $accountNames, true);
    }

    /**
     * @return array{
     *     profit_and_loss: array<string, int>,
     *     custom_expense_labels: array{
     *         custom_expense_1_label: string,
     *         custom_expense_2_label: string,
     *         custom_expense_3_label: string,
     *         custom_expense_4_label: string,
     *         custom_expense_5_label: string,
     *         custom_expense_6_label: string
     *     },
     *     monthly_sales_and_purchases: array{
     *         months: array<int, array{
     *             year_month: string,
     *             label: string,
     *             sales_amount: int,
     *             house_consumption_amount: int,
     *             misc_income_amount: int,
     *             purchases_amount: int
     *         }>,
     *         totals: array{
     *             sales_amount: int,
     *             house_consumption_amount: int,
     *             misc_income_amount: int,
     *             purchases_amount: int
     *         }
     *     },
     *     depreciation_calculation: array{
     *         entries: array<int, array{
     *             fixed_asset_name: string,
     *             quantity: int,
     *             acquisition_year_month: ?string,
     *             depreciation_base_amount: ?int,
     *             depreciation_method: ?string,
     *             useful_life: ?int,
     *             depreciation_rate: ?string,
     *             months: int,
     *             ordinary_amount: int,
     *             total_amount: int,
     *             business_usage_ratio: string|int|float,
     *             deductible_amount: int,
     *             ending_undepreciated_balance: ?int
     *         }>,
     *         totals: array{
     *             ordinary_amount: int,
     *             total_amount: int,
     *             deductible_amount: int,
     *             ledger_depreciation_expense: int,
     *             difference: int
     *         }
     *     },
     *     balance_sheet: array{
     *         income_before_blue_return_deduction: int,
     *         sections: array<string, array{
     *             type: string,
     *             label: string,
     *             opening_total_balance: int,
     *             ending_total_balance: int,
     *             rows: array<int, array{
     *                 account_id: int,
     *                 account_name: string,
     *                 opening_balance: int,
     *                 ending_balance: int,
     *                 rows: array<int, array{
     *                     sub_account_id: int,
     *                     sub_account_name: string,
     *                     opening_balance: int,
     *                     ending_balance: int
     *                 }>
     *             }>
     *         }>,
     *         totals: array{
     *             opening: array{
     *                 asset: int,
     *                 liability: int,
     *                 equity: int
     *             },
     *             ending: array{
     *                 asset: int,
     *                 liability: int,
     *                 equity: int
     *             }
     *         }
     *     }
     * }
     */
    public function calculateBlueReturnStatement(int $blueReturnDeduction): array
    {
        return app(BlueReturnStatementCalculator::class)->calculate($this, $blueReturnDeduction);
    }

    /**
     * 青色申告決算書のPDF（バイナリ文字列）を生成する。
     *
     * @param  array<string, string>  $header  住所・氏名などヘッダー欄の帳簿外情報
     */
    public function generateBlueReturnStatementPdf(int $blueReturnDeduction, array $header = []): string
    {
        return app(BlueReturnStatementPdfGenerator::class)->generate($this, $blueReturnDeduction, $header);
    }

    /**
     * @param  array<string, array<string, mixed>>  $inputs
     * @return Collection<int, BlueReturnInput>
     */
    public function saveBlueReturnInputs(array $inputs, User $actor): Collection
    {
        return app(BlueReturnInputRegistrar::class)->saveMany($this, $inputs, $actor);
    }

    /**
     * @param  array<string, mixed>  $value
     */
    public function saveBlueReturnInput(string $key, array $value, User $actor): BlueReturnInput
    {
        return app(BlueReturnInputRegistrar::class)->save($this, $key, $value, $actor);
    }

    public function blueReturnInput(string $key): ?BlueReturnInput
    {
        return $this->blueReturnInputs()->where('key', $key)->first();
    }

    public function calculateAmountSummary(): array
    {
        return app(FiscalYearSummaryCalculator::class)->calculateAmountSummary($this);
    }

    public function calculateBalanceSummary(): array
    {
        return app(FiscalYearBalanceCalculator::class)->calculate($this);
    }

    /**
     * @return array{
     *     next_year: int,
     *     general_opening_entries: array<int, array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'}>,
     *     fixed_asset_opening_entries: array<int, array{fixed_asset_id: int, account_name: string, sub_account_name: string, amount: int}>,
     *     capital_entry: array{account_name: string, sub_account_name: string, amount: int, type: 'debit'|'credit'},
     *     current_profit: int
     * }
     */
    public function calculateRolloverData(): array
    {
        return app(FiscalYearRolloverDataCalculator::class)->calculate($this);
    }

    public function registerOpeningEntry(array $entries, User $actor): ?Transaction
    {
        return app(OpeningEntryRegistrar::class)->register($this, $entries, $actor);
    }

    public function closedBy()
    {
        return $this->belongsTo(User::class, 'closed_by');
    }

    public function close(User $user): self
    {
        return app(FiscalYearCloser::class)->close($this, $user);
    }
}
