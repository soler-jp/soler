<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Concerns\SkipActorGuard;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RecurringIncomeRealizationService
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        private readonly PlannedTransactionConfirmer $plannedTransactionConfirmer,
        private readonly TransactionRegistrar $transactionRegistrar,
    ) {}

    public function realize(
        Transaction $plannedTransaction,
        array $input,
        User $actor,
    ): Collection {
        $this->authorizeBusinessUnitAccess($plannedTransaction, $actor, 'この予定取引を実現する権限がありません。');

        $plannedTransaction->loadMissing('fiscalYear', 'recurringTransactionPlan.businessUnit', 'journalEntries');

        if (! $plannedTransaction->is_planned) {
            throw ValidationException::withMessages([
                'transaction' => ['予定取引のみ実現できます。'],
            ]);
        }

        $plan = $plannedTransaction->recurringTransactionPlan;

        if (! $plan instanceof RecurringTransactionPlan || $plan->type !== RecurringTransactionPlan::TYPE_INCOME) {
            throw ValidationException::withMessages([
                'transaction' => ['収入の予定取引のみ実現できます。'],
            ]);
        }

        $validator = Validator::make($input, [
            'input_mode' => ['nullable', 'in:gross,net_tax'],
            'amount' => ['nullable', 'integer', 'min:1'],
            'net_amount' => ['nullable', 'integer', 'min:1'],
            'tax_amount' => ['nullable', 'integer', 'min:0'],
            'withholding_tax_amount' => ['nullable', 'integer', 'min:0'],
            'receipt_date' => ['required', 'date'],
            'receipt_sub_account_id' => ['required', $plan->businessUnit->subAccountExistsRule()],
            'tax_option' => ['nullable', 'in:8,10'],
        ], [], [
            'input_mode' => __('recurring_income_realizations.fields.input_mode'),
            'amount' => __('recurring_income_realizations.fields.amount'),
            'net_amount' => __('recurring_income_realizations.fields.net_amount'),
            'tax_amount' => __('recurring_income_realizations.fields.tax_amount'),
            'tax_option' => __('recurring_income_realizations.fields.tax_rate'),
            'withholding_tax_amount' => __('recurring_income_realizations.fields.withholding_tax_amount'),
            'receipt_date' => __('recurring_income_realizations.fields.receipt_date'),
            'receipt_sub_account_id' => __('recurring_income_realizations.fields.receipt_sub_account'),
        ]);

        $validator->sometimes('amount', ['required', 'integer', 'min:1'], fn ($payload): bool => ($payload->input_mode ?? 'gross') === 'gross');
        $validator->sometimes('net_amount', ['required', 'integer', 'min:1'], fn ($payload): bool => $payload->input_mode === 'net_tax');
        $validator->sometimes('tax_amount', ['required', 'integer', 'min:0'], fn ($payload): bool => $payload->input_mode === 'net_tax');
        $validator->sometimes('tax_option', ['required', 'in:8,10'], fn ($payload): bool => ($payload->input_mode ?? 'gross') === 'gross');
        $validator->sometimes('tax_option', ['prohibited'], fn ($payload): bool => ($payload->input_mode ?? 'gross') === 'net_tax');

        $validated = $validator->validate();

        $fiscalYear = $plannedTransaction->fiscalYear;

        if ($fiscalYear === null) {
            throw ValidationException::withMessages([
                'transaction' => ['予定取引の会計年度が見つかりません。'],
            ]);
        }

        $validated = $this->normalizeValidatedInput($validated, $fiscalYear->is_taxable);

        $receiptDate = Carbon::parse($validated['receipt_date']);
        $plannedDate = $plannedTransaction->date?->copy();

        if ($plannedDate === null) {
            throw ValidationException::withMessages([
                'transaction' => ['予定取引の日付が見つかりません。'],
            ]);
        }

        if (
            $receiptDate->year !== $plannedDate->year
            || $receiptDate->month !== $plannedDate->month
        ) {
            if ($receiptDate->lt($plannedDate)) {
                throw ValidationException::withMessages([
                    'receipt_date' => ['この実装では、別の月で予定日より前の受取日は実現できません。'],
                ]);
            }
        }

        $realizationData = $this->buildRealizationData(
            $plannedTransaction,
            $plan,
            $validated,
            $receiptDate,
        );

        if ($plan->interval === 'yearly') {
            return collect([
                $this->confirmPlannedTransaction(
                    $plannedTransaction,
                    $actor,
                    $realizationData['transaction'],
                    $realizationData['journal_entries'],
                ),
            ]);
        }

        if (
            $receiptDate->year !== $plannedDate->year
            || $receiptDate->month !== $plannedDate->month
        ) {
            return $this->realizeWithAccountsReceivable(
                $plannedTransaction,
                $plan,
                $realizationData,
                $receiptDate,
                $actor,
            );
        }

        return collect([
            $this->confirmPlannedTransaction(
                $plannedTransaction,
                $actor,
                $realizationData['transaction'],
                $realizationData['journal_entries'],
            ),
        ]);
    }

    private function realizeWithAccountsReceivable(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        array $realizationData,
        Carbon $receiptDate,
        User $actor,
    ): Collection {
        return DB::transaction(function () use (
            $plannedTransaction,
            $plan,
            $realizationData,
            $receiptDate,
            $actor,
        ): Collection {
            $accountsReceivableSubAccount = $plan->businessUnit->getSubAccountByName('売掛金', '売掛金');

            if ($accountsReceivableSubAccount === null) {
                throw ValidationException::withMessages([
                    'receipt_sub_account_id' => ['売掛金の補助科目が見つかりません。'],
                ]);
            }

            $creditEntry = [
                'sub_account_id' => $plan->credit_sub_account_id,
                'type' => 'credit',
            ];

            if (($realizationData['credit_input_mode'] ?? 'gross') === 'net_tax') {
                $creditEntry['net_amount'] = $realizationData['credit_net_amount'];
                $creditEntry['tax_amount'] = $realizationData['credit_tax_amount'];
            } else {
                $creditEntry['gross_amount'] = $realizationData['gross_amount'];
            }

            if (array_key_exists('credit_tax_type', $realizationData) && $realizationData['credit_tax_type'] !== null) {
                $creditEntry['tax_type'] = $realizationData['credit_tax_type'];
            }

            $confirmedSalesTransaction = $this->plannedTransactionConfirmer->confirm(
                $plannedTransaction,
                $actor,
                $this->buildTransactionOverrides(
                    $plannedTransaction,
                    $plannedTransaction->date ?? $receiptDate,
                    $realizationData['gross_amount'],
                ),
                [
                    [
                        'sub_account_id' => $accountsReceivableSubAccount->id,
                        'type' => 'debit',
                        'gross_amount' => $realizationData['gross_amount'],
                        'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                    ],
                    $creditEntry,
                ],
            );

            $settlementEntries = [
                [
                    'sub_account_id' => $realizationData['receipt_sub_account_id'],
                    'type' => 'debit',
                    'gross_amount' => $realizationData['gross_amount'] - $realizationData['withholding_tax_amount'],
                    'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                ],
            ];

            if ($realizationData['withholding_tax_amount'] > 0) {
                $settlementEntries[] = [
                    'sub_account_id' => $plan->withholding_sub_account_id,
                    'type' => 'debit',
                    'gross_amount' => $realizationData['withholding_tax_amount'],
                    'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                ];
            }

            $settlementEntries[] = [
                'sub_account_id' => $accountsReceivableSubAccount->id,
                'type' => 'credit',
                'gross_amount' => $realizationData['gross_amount'],
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ];

            $settlementTransaction = $this->transactionRegistrar->register(
                $confirmedSalesTransaction->fiscalYear,
                [
                    'date' => $receiptDate->toDateString(),
                    'description' => $confirmedSalesTransaction->description,
                    'counterparty_id' => $confirmedSalesTransaction->counterparty_id,
                    'settled_transaction_id' => $confirmedSalesTransaction->id,
                    'is_planned' => $receiptDate->copy()->startOfDay()->gt(now()->startOfDay()),
                    'created_by' => $actor->id,
                ],
                $settlementEntries,
                $actor,
            );

            return collect([
                $confirmedSalesTransaction,
                $settlementTransaction,
            ]);
        }, attempts: 5);
    }

    private function normalizeValidatedInput(array $validated, bool $isTaxableFiscalYear): array
    {
        if (($validated['input_mode'] ?? 'gross') !== 'net_tax') {
            return $validated;
        }

        if (! $isTaxableFiscalYear) {
            throw ValidationException::withMessages([
                'input_mode' => ['免税年度では税込金額で入力してください。'],
            ]);
        }

        $detectedTaxOption = self::detectTaxOptionFromNetTax(
            (int) ($validated['net_amount'] ?? 0),
            (int) ($validated['tax_amount'] ?? 0),
        );

        if ($detectedTaxOption === null) {
            throw ValidationException::withMessages([
                'tax_amount' => [__('recurring_income_realizations.validation.net_tax_invalid_rate')],
            ]);
        }

        $validated['tax_option'] = $detectedTaxOption;

        return $validated;
    }

    /**
     * @return array{
     *     transaction: array<string, int|string|null>,
     *     journal_entries: array<int, array<string, int|string|null>>,
     *     gross_amount: int,
     *     withholding_tax_amount: int,
     *     receipt_sub_account_id: int,
     *     credit_input_mode: 'gross'|'net_tax',
     *     credit_tax_type?: string|null,
     *     credit_net_amount?: int,
     *     credit_tax_amount?: int
     * }
     */
    private function buildRealizationData(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        array $validated,
        Carbon $receiptDate,
    ): array {
        if ($plannedTransaction->fiscalYear?->is_taxable !== true) {
            return $this->buildExemptGrossRealizationData($plannedTransaction, $plan, $validated, $receiptDate);
        }

        if (($validated['input_mode'] ?? 'gross') === 'net_tax') {
            return $this->buildTaxableNetTaxRealizationData($plannedTransaction, $plan, $validated, $receiptDate);
        }

        return $this->buildTaxableGrossRealizationData($plannedTransaction, $plan, $validated, $receiptDate);
    }

    /**
     * @return array{
     *     transaction: array<string, int|string|null>,
     *     journal_entries: array<int, array<string, int|string|null>>,
     *     gross_amount: int,
     *     withholding_tax_amount: int,
     *     receipt_sub_account_id: int,
     *     credit_input_mode: 'gross',
     *     credit_tax_type?: string|null
     * }
     */
    private function buildExemptGrossRealizationData(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        array $validated,
        Carbon $receiptDate,
    ): array {
        $grossAmount = (int) $validated['amount'];
        $withholdingTaxAmount = (int) ($validated['withholding_tax_amount'] ?? 0);
        $receiptSubAccountId = (int) $validated['receipt_sub_account_id'];

        return [
            'transaction' => $this->buildTransactionOverrides($plannedTransaction, $receiptDate, $grossAmount),
            'journal_entries' => $this->buildGrossJournalEntries(
                $plan,
                $receiptSubAccountId,
                $grossAmount,
                $withholdingTaxAmount,
                null,
            ),
            'gross_amount' => $grossAmount,
            'withholding_tax_amount' => $withholdingTaxAmount,
            'receipt_sub_account_id' => $receiptSubAccountId,
            'credit_input_mode' => 'gross',
            'credit_tax_type' => null,
        ];
    }

    /**
     * @return array{
     *     transaction: array<string, int|string|null>,
     *     journal_entries: array<int, array<string, int|string|null>>,
     *     gross_amount: int,
     *     withholding_tax_amount: int,
     *     receipt_sub_account_id: int,
     *     credit_input_mode: 'gross',
     *     credit_tax_type: string
     * }
     */
    private function buildTaxableGrossRealizationData(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        array $validated,
        Carbon $receiptDate,
    ): array {
        $grossAmount = (int) $validated['amount'];
        $withholdingTaxAmount = (int) ($validated['withholding_tax_amount'] ?? 0);
        $receiptSubAccountId = (int) $validated['receipt_sub_account_id'];
        $taxType = $this->resolveTaxType((string) $validated['tax_option']);

        return [
            'transaction' => $this->buildTransactionOverrides($plannedTransaction, $receiptDate, $grossAmount),
            'journal_entries' => $this->buildGrossJournalEntries(
                $plan,
                $receiptSubAccountId,
                $grossAmount,
                $withholdingTaxAmount,
                $taxType,
            ),
            'gross_amount' => $grossAmount,
            'withholding_tax_amount' => $withholdingTaxAmount,
            'receipt_sub_account_id' => $receiptSubAccountId,
            'credit_input_mode' => 'gross',
            'credit_tax_type' => $taxType,
        ];
    }

    /**
     * @return array{
     *     transaction: array<string, int|string|null>,
     *     journal_entries: array<int, array<string, int|string|null>>,
     *     gross_amount: int,
     *     withholding_tax_amount: int,
     *     receipt_sub_account_id: int,
     *     credit_input_mode: 'net_tax',
     *     credit_tax_type: string,
     *     credit_net_amount: int,
     *     credit_tax_amount: int
     * }
     */
    private function buildTaxableNetTaxRealizationData(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        array $validated,
        Carbon $receiptDate,
    ): array {
        $netAmount = (int) $validated['net_amount'];
        $taxAmount = (int) $validated['tax_amount'];
        $grossAmount = $netAmount + $taxAmount;
        $withholdingTaxAmount = (int) ($validated['withholding_tax_amount'] ?? 0);
        $receiptSubAccountId = (int) $validated['receipt_sub_account_id'];
        $taxType = $this->resolveTaxType((string) $validated['tax_option']);

        return [
            'transaction' => $this->buildTransactionOverrides($plannedTransaction, $receiptDate, $grossAmount),
            'journal_entries' => $this->buildNetTaxJournalEntries(
                $plan,
                $receiptSubAccountId,
                $netAmount,
                $taxAmount,
                $withholdingTaxAmount,
                $taxType,
            ),
            'gross_amount' => $grossAmount,
            'withholding_tax_amount' => $withholdingTaxAmount,
            'receipt_sub_account_id' => $receiptSubAccountId,
            'credit_input_mode' => 'net_tax',
            'credit_tax_type' => $taxType,
            'credit_net_amount' => $netAmount,
            'credit_tax_amount' => $taxAmount,
        ];
    }

    /**
     * @return array<string, int|string|null>
     */
    private function buildTransactionOverrides(
        Transaction $plannedTransaction,
        Carbon $receiptDate,
        int $grossAmount,
    ): array {
        return $this->transactionRegistrar->buildPlannedTransactionData($plannedTransaction, [
            'date' => $receiptDate->toDateString(),
            'amount' => $grossAmount,
        ]);
    }

    /**
     * @return array<int, array<string, int|string|null>>
     */
    private function buildGrossJournalEntries(
        RecurringTransactionPlan $plan,
        int $receiptSubAccountId,
        int $grossAmount,
        int $withholdingTaxAmount,
        ?string $taxType,
    ): array {
        $entries = [
            [
                'sub_account_id' => $receiptSubAccountId,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $plan->is_withholding
                    ? $grossAmount - $withholdingTaxAmount
                    : $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ];

        if ($plan->is_withholding) {
            $entries[] = [
                'sub_account_id' => $plan->withholding_sub_account_id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $withholdingTaxAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ];
        }

        $creditEntry = [
            'sub_account_id' => $plan->credit_sub_account_id,
            'type' => JournalEntry::TYPE_CREDIT,
            'gross_amount' => $grossAmount,
        ];

        if ($taxType !== null) {
            $creditEntry['tax_type'] = $taxType;
        }

        $entries[] = $creditEntry;

        return $entries;
    }

    /**
     * @return array<int, array<string, int|string|null>>
     */
    private function buildNetTaxJournalEntries(
        RecurringTransactionPlan $plan,
        int $receiptSubAccountId,
        int $netAmount,
        int $taxAmount,
        int $withholdingTaxAmount,
        string $taxType,
    ): array {
        $grossAmount = $netAmount + $taxAmount;
        $entries = [
            [
                'sub_account_id' => $receiptSubAccountId,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $plan->is_withholding
                    ? $grossAmount - $withholdingTaxAmount
                    : $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ];

        if ($plan->is_withholding) {
            $entries[] = [
                'sub_account_id' => $plan->withholding_sub_account_id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $withholdingTaxAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ];
        }

        $entries[] = [
            'sub_account_id' => $plan->credit_sub_account_id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => $netAmount,
            'tax_amount' => $taxAmount,
            'tax_type' => $taxType,
        ];

        return $entries;
    }

    private function resolveTaxType(string $taxOption): string
    {
        return match ($taxOption) {
            '8' => JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
            default => JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
        };
    }

    private function confirmPlannedTransaction(
        Transaction $plannedTransaction,
        User $actor,
        array $transactionData,
        array $journalEntries,
    ): Transaction {
        return $this->plannedTransactionConfirmer->confirm(
            $plannedTransaction,
            $actor,
            $transactionData,
            $journalEntries,
        );
    }

    #[SkipActorGuard('純額+税額から税率オプションを推定する純粋関数。認可対象のリソースを引数に持たない。')]
    public static function detectTaxOptionFromNetTax(int $netAmount, int $taxAmount): ?string
    {
        $candidates = collect(['8', '10'])
            ->map(fn (string $taxOption): array => [
                'tax_option' => $taxOption,
                'diff' => abs(intdiv($netAmount * (int) $taxOption, 100) - $taxAmount),
            ]);

        $exactMatches = $candidates
            ->filter(fn (array $candidate): bool => $candidate['diff'] === 0)
            ->values();

        if ($exactMatches->count() === 1) {
            return $exactMatches->first()['tax_option'];
        }

        $nearMatches = $candidates
            ->filter(fn (array $candidate): bool => $candidate['diff'] <= 1)
            ->sortBy('diff')
            ->values();

        if ($nearMatches->count() === 1) {
            return $nearMatches->first()['tax_option'];
        }

        return null;
    }
}
