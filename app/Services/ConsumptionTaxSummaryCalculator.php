<?php

namespace App\Services;

use App\Concerns\SkipActorGuard;
use App\Models\Account;
use App\Models\Counterparty;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Transaction;
use Carbon\Carbon;
use Illuminate\Support\Collection;

#[SkipActorGuard('read-only な消費税サマリ計算。呼び出し側で FiscalYear を actor でガードする前提。')]
class ConsumptionTaxSummaryCalculator
{
    private const SALES_TAX_CALCULATION_METHOD_REVERSE = 'reverse';

    private const INPUT_TAX_CALCULATION_METHOD_ITEMIZED = 'itemized';

    private const PAYMENT_CALCULATION_TYPE_GENERAL = 'general';

    private const PAYMENT_CALCULATION_STATUS_AVAILABLE = 'available';

    private const PAYMENT_CALCULATION_STATUS_REFERENCE_ONLY = 'reference_only';

    private const STANDARD_RATE_GROSS_DIVISOR = 110;

    private const REDUCED_RATE_GROSS_DIVISOR = 108;

    private const TAX_BASE_TRUNCATION_UNIT = 1000;

    private const PAYMENT_TAX_TRUNCATION_UNIT = 100;

    private const LOCAL_TAX_NUMERATOR = 22;

    private const LOCAL_TAX_DENOMINATOR = 78;

    private const STANDARD_RATE_NATIONAL_TAX_NUMERATOR = 78;

    private const STANDARD_RATE_NATIONAL_TAX_DENOMINATOR = 1000;

    private const REDUCED_RATE_NATIONAL_TAX_NUMERATOR = 624;

    private const REDUCED_RATE_NATIONAL_TAX_DENOMINATOR = 10000;

    private const INVOICE_CLASS_NOT_APPLICABLE = 'not_applicable';

    private const INVOICE_CLASS_WITH_INVOICE = 'with_invoice';

    private const INVOICE_CLASS_WITHOUT_INVOICE = 'without_invoice';

    private const INVOICE_REASON_EXPLICIT_QUALIFIED = 'explicit_qualified';

    private const INVOICE_REASON_DEFAULT_ASSUMPTION = 'default_assumption';

    private const INVOICE_REASON_EXPLICIT_NON_QUALIFIED = 'explicit_non_qualified';

    private const DEDUCTION_REASON_INVOICE_CLASS_FULL_DEDUCTION = 'invoice_class_full_deduction';

    private const DEDUCTION_REASON_PRE_INVOICE_SYSTEM = 'pre_invoice_system';

    private const DEDUCTION_REASON_SMALL_PURCHASE_SPECIAL = 'small_purchase_special';

    private const DEDUCTION_REASON_TRANSITIONAL_MEASURE = 'transitional_measure';

    private const DEDUCTION_REASON_NO_DEDUCTION = 'no_deduction';

    private const PRE_INVOICE_SYSTEM_ENDED_AT = '2023-10-01';

    private const SMALL_PURCHASE_SPECIAL_STARTED_AT = '2023-10-01';

    private const SMALL_PURCHASE_SPECIAL_ENDED_AT = '2029-10-01';

    private const RULE_PERIOD_TRANSITIONAL_80 = '2023-10-01_to_2026-09-30';

    private const RULE_PERIOD_TRANSITIONAL_70 = '2026-10-01_to_2028-09-30';

    private const RULE_PERIOD_TRANSITIONAL_50 = '2028-10-01_to_2030-09-30';

    private const RULE_PERIOD_TRANSITIONAL_30 = '2030-10-01_to_2031-09-30';

    private const RULE_PERIOD_NO_DEDUCTION = '2031-10-01_or_later';

    private const ASSUMPTION_NOTE_TRANSITIONAL_ANNUAL_CAP = 'transitional_annual_cap';

    private const ASSUMPTION_NOTE_SMALL_PURCHASE_BUSINESS_REQUIREMENT = 'small_purchase_business_requirement';

    private const TRANSITIONAL_CAP_TEN_BILLION_YEN = 1000000000;

    private const TRANSITIONAL_CAP_ONE_BILLION_YEN = 100000000;

    private const AMOUNT_CLASS_BELOW_TEN_THOUSAND_YEN = 'below_ten_thousand_yen';

    private const AMOUNT_CLASS_AT_OR_ABOVE_TEN_THOUSAND_YEN = 'at_or_above_ten_thousand_yen';

    private const SMALL_PURCHASE_THRESHOLD = 10000;

    private const OPENING_INVENTORY_ACCOUNT_NAME = '期首商品（棚卸高）';

    private const PURCHASE_ACCOUNT_NAME = '仕入金額';

    private const ENDING_INVENTORY_ACCOUNT_NAME = '期末商品（棚卸高）';

    /**
     * @return array{
     *     applicability: array{status: 'applicable'|'simulation_exempt'},
     *     sales: array{
     *         items: array<int, array<string, int|string|null>>,
     *         summary: array{
     *             standard_rate: array{label: string, gross_amount: int, tax_amount: int},
     *             reduced_rate: array{label: string, gross_amount: int, tax_amount: int},
     *             tax_exempt: array{label: string, gross_amount: int, tax_amount: null},
     *             non_taxable: array{label: string, gross_amount: int, tax_amount: null},
     *             out_of_scope: array{label: string, gross_amount: int, tax_amount: null},
     *             total: array{label: string, gross_amount: int, tax_amount: int}
     *         }
     *     },
     *     sales_tax_calculation: array{
     *         method: string|null,
     *         rates: array<int, array{
     *             tax_type: string,
     *             label: string,
     *             gross_amount: int,
     *             taxable_transfer_amount: int,
     *             tax_base_amount: int,
     *             national_tax_amount: int,
     *             sales_tax_amount: int
     *         }>,
     *         total: array{
     *             gross_amount: int,
     *             taxable_transfer_amount: int,
     *             tax_base_amount: int,
     *             national_tax_amount: int,
     *             sales_tax_amount: int
     *         }
     *     },
     *     input_tax_deduction: array{
     *         method: string|null,
     *         standard_rate: array{
     *             label: string,
     *             gross_amount: int,
     *             tax_amount: int,
     *         },
     *         reduced_rate: array{
     *             label: string,
     *             gross_amount: int,
     *             tax_amount: int,
     *         },
     *         transitional_purchase_amount: int,
     *         transitional_deemed_tax_amount: int,
     *         total: array{gross_amount: int, tax_amount: int}
     *     },
     *     purchases: array{
     *         items: array<int, array<string, int|string|null>>,
     *         matrix: array{
     *             rows: array{
     *                 below_ten_thousand_yen: array<string, mixed>,
     *                 at_or_above_ten_thousand_yen: array<string, mixed>
     *             },
     *             standard_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *             reduced_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *             tax_exempt: array{label: string, gross_amount: int, tax_amount: int|null},
     *             non_taxable: array{label: string, gross_amount: int, tax_amount: int|null},
     *             out_of_scope: array{label: string, gross_amount: int, tax_amount: int|null},
     *             total: array{label: string, gross_amount: int, tax_amount: int}
     *         }
     *     },
     *     expenses: array{
     *         items: array<int, array<string, int|string|null>>,
     *         matrix: array{
     *             rows: array{
     *                 below_ten_thousand_yen: array<string, mixed>,
     *                 at_or_above_ten_thousand_yen: array<string, mixed>
     *             },
     *             standard_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *             reduced_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *             tax_exempt: array{label: string, gross_amount: int, tax_amount: int|null},
     *             non_taxable: array{label: string, gross_amount: int, tax_amount: int|null},
     *             out_of_scope: array{label: string, gross_amount: int, tax_amount: int|null},
     *             total: array{label: string, gross_amount: int, tax_amount: int}
     *         }
     *     },
     *     fixed_assets: array{
     *         items: array<int, array<string, int|string|null>>,
     *         matrix: array{
     *             rows: array{
     *                 below_ten_thousand_yen: array<string, mixed>,
     *                 at_or_above_ten_thousand_yen: array<string, mixed>
     *             },
     *             standard_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *             reduced_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *             tax_exempt: array{label: string, gross_amount: int, tax_amount: int|null},
     *             non_taxable: array{label: string, gross_amount: int, tax_amount: int|null},
     *             out_of_scope: array{label: string, gross_amount: int, tax_amount: int|null},
     *             total: array{label: string, gross_amount: int, tax_amount: int}
     *         }
     *     },
     *     payment_calculations: array{
     *         general: array{
     *             type: string,
     *             status: 'available'|'reference_only',
     *             input_tax_calculation_method: string,
     *             sales_tax_amount: int,
     *             input_tax_amount: int,
     *             amount: int,
     *             national_tax: array{
     *                 sales_tax_amount: int,
     *                 input_tax_amount: int,
     *                 payable: int,
     *                 refund: int
     *             },
     *             local_tax: array{payable: int, refund: int},
     *             total_payable: int,
     *             total_refund: int,
     *             assumption_notes: array<int, string>
     *         },
     *         simplified: null,
     *         two_tenths: null,
     *         three_tenths: null
     *     }
     * }
     */
    public function calculate(FiscalYear $fiscalYear): array
    {
        $transactions = $this->loadActualTransactions($fiscalYear);
        $salesItems = $this->buildSalesItems($transactions);
        $purchaseItems = $this->buildExpenseItems($transactions, purchasesOnly: true);
        $expenseItems = $this->buildExpenseItems($transactions, purchasesOnly: false);
        $fixedAssetItems = $this->buildFixedAssetItems($transactions);
        $salesTaxCalculation = $this->buildSalesTaxCalculation($salesItems);
        $inputTaxDeduction = $this->buildInputTaxDeduction([
            ...$purchaseItems,
            ...$expenseItems,
            ...$fixedAssetItems,
        ]);
        $purchaseMatrix = $this->buildInputTaxMatrix($fiscalYear, $purchaseItems);
        $expenseMatrix = $this->buildInputTaxMatrix($fiscalYear, $expenseItems);
        $fixedAssetMatrix = $this->buildInputTaxMatrix($fiscalYear, $fixedAssetItems);

        return [
            'applicability' => [
                'status' => $fiscalYear->is_taxable ? 'applicable' : 'simulation_exempt',
            ],
            'sales' => [
                'items' => $salesItems,
                'summary' => $this->buildSalesSummary($salesItems),
            ],
            'sales_tax_calculation' => $salesTaxCalculation,
            'input_tax_deduction' => $inputTaxDeduction,
            'purchases' => [
                'items' => $purchaseItems,
                'matrix' => $purchaseMatrix,
            ],
            'expenses' => [
                'items' => $expenseItems,
                'matrix' => $expenseMatrix,
            ],
            'fixed_assets' => [
                'items' => $fixedAssetItems,
                'matrix' => $fixedAssetMatrix,
            ],
            'payment_calculations' => $this->buildPaymentCalculations(
                $fiscalYear,
                $salesTaxCalculation,
                $inputTaxDeduction,
                [$purchaseMatrix, $expenseMatrix, $fixedAssetMatrix],
            ),
        ];
    }

    /**
     * @return Collection<int, Transaction>
     */
    private function loadActualTransactions(FiscalYear $fiscalYear): Collection
    {
        return Transaction::query()
            ->with([
                'journalEntries.subAccount.account:id,name,type',
                'acquiredFixedAsset.account:id,name',
                'counterparty.qualificationEvents',
            ])
            ->whereBelongsTo($fiscalYear)
            ->where('is_active', true)
            ->where('is_planned', false)
            ->orderBy('date')
            ->orderBy('id')
            ->get();
    }

    /**
     * @param  Collection<int, Transaction>  $transactions
     * @return array<int, array<string, int|string|null>>
     */
    private function buildSalesItems(Collection $transactions): array
    {
        return $transactions
            ->flatMap(function (Transaction $transaction): Collection {
                return $transaction->journalEntries
                    ->filter(fn (JournalEntry $entry): bool => $entry->subAccount->account->type === Account::TYPE_REVENUE)
                    ->map(fn (JournalEntry $entry): array => $this->buildJournalEntryItem(
                        $transaction,
                        $entry,
                        JournalEntry::TYPE_CREDIT,
                        'sales',
                    ));
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, int|string|null>>  $salesItems
     * @return array{
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     tax_exempt: array{label: string, gross_amount: int, tax_amount: null},
     *     non_taxable: array{label: string, gross_amount: int, tax_amount: null},
     *     out_of_scope: array{label: string, gross_amount: int, tax_amount: null},
     *     total: array{label: string, gross_amount: int, tax_amount: int}
     * }
     */
    private function buildSalesSummary(array $salesItems): array
    {
        $items = collect($salesItems);

        $standardRateGross = $this->sumGrossByTaxTypes($items, [
            JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
        ]);
        $standardRateTax = $this->sumTaxByTaxTypes($items, [
            JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
        ]);
        $reducedRateGross = $this->sumGrossByTaxTypes($items, [
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
        ]);
        $reducedRateTax = $this->sumTaxByTaxTypes($items, [
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
        ]);
        $taxExemptGross = $this->sumGrossByTaxTypes($items, [
            JournalEntry::TAX_TYPE_ZERO_RATED,
        ]);
        $nonTaxableGross = $this->sumGrossByTaxTypes($items, [
            JournalEntry::TAX_TYPE_EXEMPT,
        ]);
        $outOfScopeGross = $this->sumGrossByTaxTypes($items, [
            JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            null,
        ]);

        return [
            'standard_rate' => [
                'label' => '10%',
                'gross_amount' => $standardRateGross,
                'tax_amount' => $standardRateTax,
            ],
            'reduced_rate' => [
                'label' => '8%',
                'gross_amount' => $reducedRateGross,
                'tax_amount' => $reducedRateTax,
            ],
            'tax_exempt' => [
                'label' => '免税取引',
                'gross_amount' => $taxExemptGross,
                'tax_amount' => null,
            ],
            'non_taxable' => [
                'label' => '非課税取引',
                'gross_amount' => $nonTaxableGross,
                'tax_amount' => null,
            ],
            'out_of_scope' => [
                'label' => '不課税取引',
                'gross_amount' => $outOfScopeGross,
                'tax_amount' => null,
            ],
            'total' => [
                'label' => '合計',
                'gross_amount' => $standardRateGross + $reducedRateGross + $taxExemptGross + $nonTaxableGross + $outOfScopeGross,
                'tax_amount' => $standardRateTax + $reducedRateTax,
            ],
        ];
    }

    /**
     * @param  array<int, array<string, int|string|null>>  $salesItems
     * @return array{
     *     method: string|null,
     *     rates: array<int, array{
     *         tax_type: string,
     *         label: string,
     *         gross_amount: int,
     *         taxable_transfer_amount: int,
     *         tax_base_amount: int,
     *         national_tax_amount: int,
     *         sales_tax_amount: int
     *     }>,
     *     total: array{
     *         gross_amount: int,
     *         taxable_transfer_amount: int,
     *         tax_base_amount: int,
     *         national_tax_amount: int,
     *         sales_tax_amount: int
     *     }
     * }
     */
    private function buildSalesTaxCalculation(array $salesItems): array
    {
        $items = collect($salesItems);

        $rates = array_values(array_filter([
            $this->buildSalesTaxCalculationRateRow(
                $items,
                [JournalEntry::TAX_TYPE_TAXABLE_SALES_10, JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10],
                JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
                '10%',
                self::STANDARD_RATE_GROSS_DIVISOR,
            ),
            $this->buildSalesTaxCalculationRateRow(
                $items,
                [JournalEntry::TAX_TYPE_TAXABLE_SALES_8],
                JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
                '8%',
                self::REDUCED_RATE_GROSS_DIVISOR,
            ),
        ]));

        return [
            'method' => self::SALES_TAX_CALCULATION_METHOD_REVERSE,
            'rates' => $rates,
            'total' => [
                'gross_amount' => (int) collect($rates)->sum('gross_amount'),
                'taxable_transfer_amount' => (int) collect($rates)->sum('taxable_transfer_amount'),
                'tax_base_amount' => (int) collect($rates)->sum('tax_base_amount'),
                'national_tax_amount' => (int) collect($rates)->sum('national_tax_amount'),
                'sales_tax_amount' => (int) collect($rates)->sum('sales_tax_amount'),
            ],
        ];
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @param  array<int, string>  $taxTypes
     * @return array{
     *     tax_type: string,
     *     label: string,
     *     gross_amount: int,
     *     taxable_transfer_amount: int,
     *     tax_base_amount: int,
     *     national_tax_amount: int,
     *     sales_tax_amount: int
     * }|null
     */
    private function buildSalesTaxCalculationRateRow(
        Collection $items,
        array $taxTypes,
        string $taxType,
        string $label,
        int $taxIncludedDivisor,
    ): ?array {
        $grossAmount = $this->sumGrossByTaxTypes($items, $taxTypes);

        if ($grossAmount === 0) {
            return null;
        }

        $taxableTransferAmount = intdiv($grossAmount * 100, $taxIncludedDivisor);
        $taxBaseAmount = $this->truncateToTaxBaseUnit(
            $taxableTransferAmount,
        );
        $nationalTaxAmount = match ($taxType) {
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8 => intdiv($taxBaseAmount * self::REDUCED_RATE_NATIONAL_TAX_NUMERATOR, self::REDUCED_RATE_NATIONAL_TAX_DENOMINATOR),
            default => intdiv($taxBaseAmount * self::STANDARD_RATE_NATIONAL_TAX_NUMERATOR, self::STANDARD_RATE_NATIONAL_TAX_DENOMINATOR),
        };
        $salesTaxAmount = intdiv($taxBaseAmount * ($taxIncludedDivisor - 100), 100);

        return [
            'tax_type' => $taxType,
            'label' => $label,
            'gross_amount' => $grossAmount,
            'taxable_transfer_amount' => $taxableTransferAmount,
            'tax_base_amount' => $taxBaseAmount,
            'national_tax_amount' => $nationalTaxAmount,
            'sales_tax_amount' => $salesTaxAmount,
        ];
    }

    private function truncateToTaxBaseUnit(int $amount): int
    {
        return intdiv($amount, self::TAX_BASE_TRUNCATION_UNIT) * self::TAX_BASE_TRUNCATION_UNIT;
    }

    private function truncateToPaymentUnit(int $amount): int
    {
        return intdiv($amount, self::PAYMENT_TAX_TRUNCATION_UNIT) * self::PAYMENT_TAX_TRUNCATION_UNIT;
    }

    /**
     * @param  array<int, array<string, int|string|null>>  $inputTaxItems
     * @return array{
     *     method: string|null,
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     transitional_purchase_amount: int,
     *     transitional_deemed_tax_amount: int,
     *     total: array{
     *         gross_amount: int,
     *         tax_amount: int,
     *     }
     * }
     */
    private function buildInputTaxDeduction(array $inputTaxItems): array
    {
        $items = collect($inputTaxItems);
        $standardRateTaxTypes = [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
        ];
        $reducedRateTaxTypes = [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
        ];

        return [
            'method' => self::INPUT_TAX_CALCULATION_METHOD_ITEMIZED,
            'standard_rate' => [
                'label' => '10%',
                'gross_amount' => $this->sumGrossByTaxTypes($items, $standardRateTaxTypes),
                'tax_amount' => $this->sumInputTaxAmountByTaxTypes($items, $standardRateTaxTypes),
            ],
            'reduced_rate' => [
                'label' => '8%',
                'gross_amount' => $this->sumGrossByTaxTypes($items, $reducedRateTaxTypes),
                'tax_amount' => $this->sumInputTaxAmountByTaxTypes($items, $reducedRateTaxTypes),
            ],
            'transitional_purchase_amount' => $this->sumGrossByDeductionReason(
                $items,
                self::DEDUCTION_REASON_TRANSITIONAL_MEASURE,
            ),
            'transitional_deemed_tax_amount' => $this->sumInputTaxAmountByDeductionReason(
                $items,
                self::DEDUCTION_REASON_TRANSITIONAL_MEASURE,
            ),
            'total' => [
                'gross_amount' => $this->sumGrossByTaxTypes($items, [
                    ...$standardRateTaxTypes,
                    ...$reducedRateTaxTypes,
                ]),
                'tax_amount' => $this->sumInputTaxAmountByTaxTypes($items, [
                    ...$standardRateTaxTypes,
                    ...$reducedRateTaxTypes,
                ]),
            ],
        ];
    }

    /**
     * @param  Collection<int, Transaction>  $transactions
     * @return array<int, array<string, int|string|null>>
     */
    private function buildExpenseItems(Collection $transactions, bool $purchasesOnly): array
    {
        return $transactions
            ->flatMap(function (Transaction $transaction) use ($purchasesOnly): Collection {
                return $transaction->journalEntries
                    ->filter(function (JournalEntry $entry) use ($purchasesOnly): bool {
                        if ($entry->subAccount->account->type !== Account::TYPE_EXPENSE) {
                            return false;
                        }

                        $accountName = $entry->subAccount->account->name;

                        if (in_array($accountName, [
                            self::OPENING_INVENTORY_ACCOUNT_NAME,
                            self::ENDING_INVENTORY_ACCOUNT_NAME,
                        ], true)) {
                            return false;
                        }

                        $isPurchase = $accountName === self::PURCHASE_ACCOUNT_NAME;

                        return $purchasesOnly ? $isPurchase : ! $isPurchase;
                    })
                    ->map(fn (JournalEntry $entry): array => $this->buildJournalEntryItem(
                        $transaction,
                        $entry,
                        JournalEntry::TYPE_DEBIT,
                        $purchasesOnly ? 'purchase' : 'expense',
                    ));
            })
            ->values()
            ->all();
    }

    /**
     * @param  Collection<int, Transaction>  $transactions
     * @return array<int, array<string, int|string|null>>
     */
    private function buildFixedAssetItems(Collection $transactions): array
    {
        return $transactions
            ->filter(fn (Transaction $transaction): bool => $transaction->acquiredFixedAsset !== null)
            ->map(function (Transaction $transaction): array {
                /** @var FixedAsset $fixedAsset */
                $fixedAsset = $transaction->acquiredFixedAsset;
                $taxType = $this->inferFixedAssetTaxType($fixedAsset);

                return [
                    'category' => 'fixed_asset',
                    'transaction_id' => (int) $transaction->id,
                    'fixed_asset_id' => (int) $fixedAsset->id,
                    'journal_entry_id' => null,
                    'date' => $transaction->date->format('Y-m-d'),
                    'description' => $transaction->description,
                    'account_name' => $fixedAsset->account->name,
                    'tax_type' => $taxType,
                    'amount_class' => $this->resolveAmountClassForFixedAsset($fixedAsset),
                    'counterparty_id' => $transaction->counterparty_id,
                    'counterparty_name' => $transaction->counterparty?->name,
                    'counterparty_qualification_status' => $this->resolveCounterpartyQualificationStatusForTransaction($transaction),
                    'source_invoice_class' => $this->resolveUnderlyingInvoiceClassForTransaction($transaction, $taxType),
                    'source_invoice_reason' => $this->resolveUnderlyingInvoiceReasonForTransaction($transaction, $taxType),
                    'invoice_class' => $this->resolveInvoiceClassForTransaction($transaction, $taxType),
                    'invoice_reason' => $this->resolveInvoiceReasonForTransaction($transaction, $taxType),
                    'rule_period' => $this->resolveRulePeriodForTransaction($transaction, $taxType),
                    'deduction_rate' => $this->resolveDeductionRateForTransaction($transaction, $taxType),
                    'deduction_reason' => $this->resolveDeductionReasonForTransaction($transaction, $taxType),
                    'tax_amount_used' => $this->resolveTaxAmountUsedForTaxablePurchase(
                        $transaction,
                        $taxType,
                        (int) $fixedAsset->tax_amount,
                    ),
                    'entry_type' => JournalEntry::TYPE_DEBIT,
                    'net_amount' => (int) $fixedAsset->taxable_amount,
                    'tax_amount' => (int) $fixedAsset->tax_amount,
                    'gross_amount' => (int) $fixedAsset->acquisition_cost,
                    'signed_net_amount' => (int) $fixedAsset->taxable_amount,
                    'signed_tax_amount' => (int) $fixedAsset->tax_amount,
                    'signed_gross_amount' => (int) $fixedAsset->acquisition_cost,
                ];
            })
            ->values()
            ->all();
    }

    /**
     * @param  array<int, array<string, int|string|null>>  $items
     * @return array{
     *     rows: array{
     *         below_ten_thousand_yen: array<string, mixed>,
     *         at_or_above_ten_thousand_yen: array<string, mixed>
     *     },
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     tax_exempt: array{label: string, gross_amount: int, tax_amount: int|null},
     *     non_taxable: array{label: string, gross_amount: int, tax_amount: int|null},
     *     out_of_scope: array{label: string, gross_amount: int, tax_amount: int|null},
     *     total: array{label: string, gross_amount: int, tax_amount: int}
     * }
     */
    private function buildInputTaxMatrix(FiscalYear $fiscalYear, array $items): array
    {
        $collection = collect($items);

        $standardRateGross = $this->sumGrossByTaxTypes($collection, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
        ]);
        $standardRateTax = $this->sumTaxByTaxTypes($collection, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
        ]);
        $reducedRateGross = $this->sumGrossByTaxTypes($collection, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
        ]);
        $reducedRateTax = $this->sumTaxByTaxTypes($collection, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
        ]);
        $taxExemptGross = $this->sumGrossByTaxTypes($collection, [
            JournalEntry::TAX_TYPE_ZERO_RATED,
        ]);
        $nonTaxableGross = $this->sumGrossByTaxTypes($collection, [
            JournalEntry::TAX_TYPE_EXEMPT,
        ]);
        $outOfScopeGross = $this->sumGrossByTaxTypes($collection, [
            JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            null,
        ]);

        return [
            'rows' => $this->buildInputTaxRows($fiscalYear, $collection),
            'standard_rate' => [
                'label' => '10%',
                'gross_amount' => $standardRateGross,
                'tax_amount' => $standardRateTax,
            ],
            'reduced_rate' => [
                'label' => '8%',
                'gross_amount' => $reducedRateGross,
                'tax_amount' => $reducedRateTax,
            ],
            'tax_exempt' => [
                'label' => '免税取引',
                'gross_amount' => $taxExemptGross,
                'tax_amount' => null,
            ],
            'non_taxable' => [
                'label' => '非課税取引',
                'gross_amount' => $nonTaxableGross,
                'tax_amount' => null,
            ],
            'out_of_scope' => [
                'label' => '不課税取引',
                'gross_amount' => $outOfScopeGross,
                'tax_amount' => null,
            ],
            'total' => [
                'label' => '合計',
                'gross_amount' => $standardRateGross + $reducedRateGross + $taxExemptGross + $nonTaxableGross + $outOfScopeGross,
                'tax_amount' => $standardRateTax + $reducedRateTax,
            ],
        ];
    }

    /**
     * @param  array{
     *     method: string|null,
     *     rates: array<int, array{
     *         tax_type: string,
     *         label: string,
     *         gross_amount: int,
     *         tax_base_amount: int,
     *         national_tax_rate: string,
     *         national_tax_amount: int,
     *         local_tax_rate: string,
     *         local_tax_amount: int,
     *         sales_tax_amount: int
     *     }>,
     *     total: array{
     *         gross_amount: int,
     *         tax_base_amount: int,
     *         national_tax_amount: int,
     *         local_tax_amount: int,
     *         sales_tax_amount: int
     *     }
     * }  $salesTaxCalculation
     * @param  array{
     *     method: string|null,
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     transitional_purchase_amount: int,
     *     transitional_deemed_tax_amount: int,
     *     total: array{gross_amount: int, tax_amount: int}
     * }  $inputTaxDeduction
     * @param  array<int, array{
     *     rows: array<int, array<string, mixed>>,
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     tax_exempt: array{label: string, gross_amount: int, tax_amount: int|null},
     *     non_taxable: array{label: string, gross_amount: int, tax_amount: int|null},
     *     out_of_scope: array{label: string, gross_amount: int, tax_amount: int|null},
     *     total: array{label: string, gross_amount: int, tax_amount: int}
     * }>  $inputTaxMatrices
     * @return array{
     *     general: array{
     *         type: string,
     *         status: 'available'|'reference_only',
     *         input_tax_calculation_method: string,
     *         sales_tax_amount: int,
     *         input_tax_amount: int,
     *         amount: int,
     *         national_tax: array{
     *             sales_tax_amount: int,
     *             input_tax_amount: int,
     *             payable: int,
     *             refund: int
     *         },
     *         local_tax: array{payable: int, refund: int},
     *         total_payable: int,
     *         total_refund: int,
     *         assumption_notes: array<int, string>
     *     },
     *     simplified: null,
     *     two_tenths: null,
     *     three_tenths: null
     * }
     */
    private function buildPaymentCalculations(FiscalYear $fiscalYear, array $salesTaxCalculation, array $inputTaxDeduction, array $inputTaxMatrices): array
    {
        return [
            'general' => $this->buildGeneralPaymentCalculation($fiscalYear, $salesTaxCalculation, $inputTaxDeduction, $inputTaxMatrices),
            'simplified' => null,
            'two_tenths' => null,
            'three_tenths' => null,
        ];
    }

    /**
     * @param  array{
     *     method: string|null,
     *     rates: array<int, array{
     *         tax_type: string,
     *         label: string,
     *         gross_amount: int,
     *         tax_base_amount: int,
     *         national_tax_rate: string,
     *         national_tax_amount: int,
     *         local_tax_rate: string,
     *         local_tax_amount: int,
     *         sales_tax_amount: int
     *     }>,
     *     total: array{
     *         gross_amount: int,
     *         tax_base_amount: int,
     *         national_tax_amount: int,
     *         local_tax_amount: int,
     *         sales_tax_amount: int
     *     }
     * }  $salesTaxCalculation
     * @param  array{
     *     method: string|null,
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int},
     *     transitional_purchase_amount: int,
     *     transitional_deemed_tax_amount: int,
     *     total: array{gross_amount: int, tax_amount: int}
     * }  $inputTaxDeduction
     * @param  array<int, array{
     *     rows: array<int, array<string, mixed>>,
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     tax_exempt: array{label: string, gross_amount: int, tax_amount: int|null},
     *     non_taxable: array{label: string, gross_amount: int, tax_amount: int|null},
     *     out_of_scope: array{label: string, gross_amount: int, tax_amount: int|null},
     *     total: array{label: string, gross_amount: int, tax_amount: int}
     * }>  $inputTaxMatrices
     * @return array{
     *     type: string,
     *     status: 'available'|'reference_only',
     *     input_tax_calculation_method: string,
     *     sales_tax_amount: int,
     *     input_tax_amount: int,
     *     amount: int,
     *     national_tax: array{
     *         sales_tax_amount: int,
     *         input_tax_amount: int,
     *         payable: int,
     *         refund: int
     *     },
     *     local_tax: array{payable: int, refund: int},
     *     total_payable: int,
     *     total_refund: int,
     *     assumption_notes: array<int, string>
     * }
     */
    private function buildGeneralPaymentCalculation(FiscalYear $fiscalYear, array $salesTaxCalculation, array $inputTaxDeduction, array $inputTaxMatrices): array
    {
        $salesTaxAmountTotal = (int) $salesTaxCalculation['total']['sales_tax_amount'];
        $salesTaxNationalAmount = (int) $salesTaxCalculation['total']['national_tax_amount'];
        $inputTaxAmountTotal = (int) $inputTaxDeduction['total']['tax_amount'];
        $inputTaxNationalAmount = intdiv(
            $inputTaxAmountTotal * self::STANDARD_RATE_NATIONAL_TAX_NUMERATOR,
            self::PAYMENT_TAX_TRUNCATION_UNIT,
        );
        $assumptionNotes = $this->collectAssumptionNotesFromMatrices($inputTaxMatrices);
        $status = ! $fiscalYear->is_taxable || $assumptionNotes !== []
            ? self::PAYMENT_CALCULATION_STATUS_REFERENCE_ONLY
            : self::PAYMENT_CALCULATION_STATUS_AVAILABLE;

        $preRoundedNationalDifference = $salesTaxNationalAmount - $inputTaxNationalAmount;

        if ($preRoundedNationalDifference >= 0) {
            $nationalTaxPayable = $this->truncateToPaymentUnit($preRoundedNationalDifference);
            $nationalTaxRefund = 0;
        } else {
            $nationalTaxPayable = 0;
            $nationalTaxRefund = -$preRoundedNationalDifference;
        }

        $localTaxPayable = $nationalTaxPayable > 0
            ? $this->truncateToPaymentUnit(
                intdiv($nationalTaxPayable * self::LOCAL_TAX_NUMERATOR, self::LOCAL_TAX_DENOMINATOR),
            )
            : 0;
        $localTaxRefund = $nationalTaxRefund > 0
            ? intdiv($nationalTaxRefund * self::LOCAL_TAX_NUMERATOR, self::LOCAL_TAX_DENOMINATOR)
            : 0;

        return [
            'type' => self::PAYMENT_CALCULATION_TYPE_GENERAL,
            'status' => $status,
            'input_tax_calculation_method' => self::INPUT_TAX_CALCULATION_METHOD_ITEMIZED,
            'sales_tax_amount' => $salesTaxAmountTotal,
            'input_tax_amount' => $inputTaxAmountTotal,
            'amount' => $salesTaxAmountTotal - $inputTaxAmountTotal,
            'national_tax' => [
                'sales_tax_amount' => $salesTaxNationalAmount,
                'input_tax_amount' => $inputTaxNationalAmount,
                'payable' => $nationalTaxPayable,
                'refund' => $nationalTaxRefund,
            ],
            'local_tax' => [
                'payable' => $localTaxPayable,
                'refund' => $localTaxRefund,
            ],
            'total_payable' => $nationalTaxPayable + $localTaxPayable,
            'total_refund' => $nationalTaxRefund + $localTaxRefund,
            'assumption_notes' => $assumptionNotes,
        ];
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @param  array<int, string|null>  $taxTypes
     */
    private function sumInputTaxAmountByTaxTypes(Collection $items, array $taxTypes): int
    {
        return (int) $items
            ->filter(fn (array $item): bool => in_array($item['tax_type'], $taxTypes, true))
            ->sum(fn (array $item): int => (int) ($item['tax_amount_used'] ?? 0));
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     */
    private function sumGrossByDeductionReason(Collection $items, string $deductionReason): int
    {
        return (int) $items
            ->filter(fn (array $item): bool => $item['deduction_reason'] === $deductionReason)
            ->sum(fn (array $item): int => (int) ($item['signed_gross_amount'] ?? 0));
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     */
    private function sumInputTaxAmountByDeductionReason(Collection $items, string $deductionReason): int
    {
        return (int) $items
            ->filter(fn (array $item): bool => $item['deduction_reason'] === $deductionReason)
            ->sum(fn (array $item): int => (int) ($item['tax_amount_used'] ?? 0));
    }

    /**
     * @param  array<int, array{
     *     rows: array<int, array<string, mixed>>,
     *     standard_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     reduced_rate: array{label: string, gross_amount: int, tax_amount: int|null},
     *     tax_exempt: array{label: string, gross_amount: int, tax_amount: int|null},
     *     non_taxable: array{label: string, gross_amount: int, tax_amount: int|null},
     *     out_of_scope: array{label: string, gross_amount: int, tax_amount: int|null},
     *     total: array{label: string, gross_amount: int, tax_amount: int}
     * }>  $inputTaxMatrices
     * @return array<int, string>
     */
    private function collectAssumptionNotesFromMatrices(array $inputTaxMatrices): array
    {
        return collect($inputTaxMatrices)
            ->flatMap(fn (array $matrix): array => $matrix['rows'])
            ->flatMap(fn (array $row): array => $row['assumption_notes'])
            ->unique()
            ->values()
            ->all();
    }

    /**
     * @return array<string, int|string|null>
     */
    private function buildJournalEntryItem(
        Transaction $transaction,
        JournalEntry $entry,
        string $positiveType,
        string $category,
    ): array {
        $sign = $entry->type === $positiveType ? 1 : -1;

        return [
            'category' => $category,
            'transaction_id' => (int) $transaction->id,
            'fixed_asset_id' => null,
            'journal_entry_id' => (int) $entry->id,
            'date' => $transaction->date->format('Y-m-d'),
            'description' => $transaction->description,
            'account_name' => $entry->subAccount->account->name,
            'tax_type' => $entry->tax_type,
            'amount_class' => $this->resolveAmountClassForJournalEntry($transaction, $entry, $category),
            'counterparty_id' => $transaction->counterparty_id,
            'counterparty_name' => $transaction->counterparty?->name,
            'counterparty_qualification_status' => $this->resolveCounterpartyQualificationStatusForTransaction($transaction),
            'source_invoice_class' => $this->resolveUnderlyingInvoiceClassForTransaction($transaction, $entry->tax_type),
            'source_invoice_reason' => $this->resolveUnderlyingInvoiceReasonForTransaction($transaction, $entry->tax_type),
            'invoice_class' => $this->resolveInvoiceClassForTransaction($transaction, $entry->tax_type),
            'invoice_reason' => $this->resolveInvoiceReasonForTransaction($transaction, $entry->tax_type),
            'rule_period' => $this->resolveRulePeriodForTransaction($transaction, $entry->tax_type),
            'deduction_rate' => $this->resolveDeductionRateForTransaction($transaction, $entry->tax_type),
            'deduction_reason' => $this->resolveDeductionReasonForTransaction($transaction, $entry->tax_type),
            'tax_amount_used' => $this->resolveTaxAmountUsedForTaxablePurchase(
                $transaction,
                $entry->tax_type,
                (int) ($entry->tax_amount ?? 0),
            ),
            'entry_type' => $entry->type,
            'net_amount' => (int) $entry->net_amount,
            'tax_amount' => (int) ($entry->tax_amount ?? 0),
            'gross_amount' => (int) $entry->gross_amount,
            'signed_net_amount' => (int) $entry->net_amount * $sign,
            'signed_tax_amount' => (int) ($entry->tax_amount ?? 0) * $sign,
            'signed_gross_amount' => (int) $entry->gross_amount * $sign,
        ];
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @param  array<int, string|null>  $taxTypes
     */
    private function sumGrossByTaxTypes(Collection $items, array $taxTypes): int
    {
        return (int) $items
            ->filter(fn (array $item): bool => in_array($item['tax_type'], $taxTypes, true))
            ->sum(fn (array $item): int => (int) ($item['signed_gross_amount'] ?? 0));
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @param  array<int, string|null>  $taxTypes
     */
    private function sumNetByTaxTypes(Collection $items, array $taxTypes): int
    {
        return (int) $items
            ->filter(fn (array $item): bool => in_array($item['tax_type'], $taxTypes, true))
            ->sum(fn (array $item): int => (int) ($item['signed_net_amount'] ?? 0));
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @param  array<int, string|null>  $taxTypes
     */
    private function sumTaxByTaxTypes(Collection $items, array $taxTypes): int
    {
        return (int) $items
            ->filter(fn (array $item): bool => in_array($item['tax_type'], $taxTypes, true))
            ->sum(fn (array $item): int => (int) ($item['signed_tax_amount'] ?? 0));
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @param  array<int, string|null>  $taxTypes
     */
    private function sumTaxAmountUsedByTaxTypes(Collection $items, array $taxTypes): ?int
    {
        $filtered = $items
            ->filter(fn (array $item): bool => in_array($item['tax_type'], $taxTypes, true));

        if ($filtered->isEmpty()) {
            return null;
        }

        if ($filtered->every(fn (array $item): bool => $item['tax_amount_used'] === null)) {
            return null;
        }

        return (int) $filtered->sum(fn (array $item): int => (int) ($item['tax_amount_used'] ?? 0));
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @return array<string, mixed>
     */
    private function buildInputTaxRows(FiscalYear $fiscalYear, Collection $items): array
    {
        return $items
            ->filter(fn (array $item): bool => $this->isTaxablePurchaseTaxType($item['tax_type']))
            ->groupBy(fn (array $item): string => $this->buildInputTaxRowKey($item))
            ->map(fn (Collection $rowItems): array => $this->buildInputTaxRow($fiscalYear, $rowItems))
            ->sortBy([
                ['sort_amount_class', 'asc'],
                ['sort_invoice_class', 'asc'],
                ['sort_invoice_reason', 'asc'],
                ['sort_deduction_reason', 'asc'],
                ['sort_rule_period', 'asc'],
            ])
            ->values()
            ->map(function (array $row): array {
                unset(
                    $row['sort_amount_class'],
                    $row['sort_invoice_class'],
                    $row['sort_invoice_reason'],
                    $row['sort_deduction_reason'],
                    $row['sort_rule_period'],
                );

                return $row;
            })
            ->all();
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @return array<string, mixed>
     */
    private function buildInputTaxRow(FiscalYear $fiscalYear, Collection $items): array
    {
        /** @var array<string, int|string|null> $firstItem */
        $firstItem = $items->first();
        $amountClass = (string) $firstItem['amount_class'];
        $invoiceClass = (string) $firstItem['invoice_class'];
        $invoiceReason = $firstItem['invoice_reason'];
        $rulePeriod = $firstItem['rule_period'];
        $deductionRate = $firstItem['deduction_rate'];
        $deductionReason = $firstItem['deduction_reason'];

        return [
            'label' => $this->labelForAmountClass($amountClass),
            'amount_class' => $amountClass,
            'amount_class_label' => $this->labelForAmountClass($amountClass),
            'invoice_class' => $invoiceClass,
            'invoice_class_label' => $this->labelForInvoiceClass($invoiceClass, $deductionReason),
            'invoice_reason' => $invoiceReason,
            'rule_period' => $rulePeriod,
            'rule_period_label' => $this->labelForRulePeriod($rulePeriod, $deductionReason),
            'deduction_rate' => $deductionRate,
            'deduction_reason' => $deductionReason,
            'assumption_notes' => $this->resolveAssumptionNotesForRow($fiscalYear, $invoiceClass, $deductionReason),
            'transitional_annual_cap' => $this->resolveTransitionalAnnualCapForRow($fiscalYear, $invoiceClass, $deductionReason),
            'sort_amount_class' => $this->sortOrderForAmountClass($amountClass),
            'sort_invoice_class' => $this->sortOrderForInvoiceClass($invoiceClass),
            'sort_invoice_reason' => $this->sortOrderForInvoiceReason($invoiceReason),
            'sort_deduction_reason' => $this->sortOrderForDeductionReason($deductionReason),
            'sort_rule_period' => $this->sortOrderForRulePeriod($rulePeriod),
            'standard_rate' => [
                'gross_amount' => $this->sumGrossByTaxTypes($items, [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ]),
                'tax_amount' => $this->sumTaxByTaxTypes($items, [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ]),
                'tax_amount_used' => $this->sumTaxAmountUsedByTaxTypes($items, [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ]),
            ],
            'reduced_rate' => [
                'gross_amount' => $this->sumGrossByTaxTypes($items, [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
                ]),
                'tax_amount' => $this->sumTaxByTaxTypes($items, [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
                ]),
                'tax_amount_used' => $this->sumTaxAmountUsedByTaxTypes($items, [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
                ]),
            ],
            'gross_total' => (int) $items->sum(fn (array $item): int => (int) ($item['signed_gross_amount'] ?? 0)),
        ];
    }

    /**
     * @param  array<string, int|string|null>  $item
     */
    private function buildInputTaxRowKey(array $item): string
    {
        return implode('|', [
            (string) ($item['amount_class'] ?? ''),
            (string) ($item['invoice_class'] ?? ''),
            (string) ($item['invoice_reason'] ?? ''),
            (string) ($item['rule_period'] ?? ''),
            (string) ($item['deduction_rate'] ?? ''),
            (string) ($item['deduction_reason'] ?? ''),
        ]);
    }

    private function resolveAmountClassForJournalEntry(Transaction $transaction, JournalEntry $entry, string $category): ?string
    {
        if (! in_array($category, ['purchase', 'expense'], true)) {
            return null;
        }

        if (! $this->isTaxablePurchaseTaxType($entry->tax_type)) {
            return null;
        }

        return $this->classifySmallPurchaseAmount(
            $this->resolveTaxablePurchaseGrossAmountForTransaction($transaction),
        );
    }

    private function resolveAmountClassForFixedAsset(FixedAsset $fixedAsset): ?string
    {
        $taxType = $this->inferFixedAssetTaxType($fixedAsset);

        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        return $this->classifySmallPurchaseAmount((int) $fixedAsset->acquisition_cost);
    }

    private function resolveTaxablePurchaseGrossAmountForTransaction(Transaction $transaction): int
    {
        return (int) $transaction->journalEntries
            ->filter(function (JournalEntry $entry): bool {
                if ($entry->type !== JournalEntry::TYPE_DEBIT) {
                    return false;
                }

                if ($entry->subAccount->account->type !== Account::TYPE_EXPENSE) {
                    return false;
                }

                if (in_array($entry->subAccount->account->name, [
                    self::OPENING_INVENTORY_ACCOUNT_NAME,
                    self::ENDING_INVENTORY_ACCOUNT_NAME,
                ], true)) {
                    return false;
                }

                return $this->isTaxablePurchaseTaxType($entry->tax_type);
            })
            ->sum(fn (JournalEntry $entry): int => (int) $entry->gross_amount);
    }

    private function classifySmallPurchaseAmount(int $grossAmount): string
    {
        return $grossAmount < self::SMALL_PURCHASE_THRESHOLD
            ? self::AMOUNT_CLASS_BELOW_TEN_THOUSAND_YEN
            : self::AMOUNT_CLASS_AT_OR_ABOVE_TEN_THOUSAND_YEN;
    }

    private function resolveUnderlyingInvoiceClassForTransaction(Transaction $transaction, ?string $taxType): ?string
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return self::INVOICE_CLASS_NOT_APPLICABLE;
        }

        return $this->resolveCounterpartyQualificationStatusForTransaction($transaction) === Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED
            ? self::INVOICE_CLASS_WITHOUT_INVOICE
            : self::INVOICE_CLASS_WITH_INVOICE;
    }

    private function resolveInvoiceClassForTransaction(Transaction $transaction, ?string $taxType): ?string
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return self::INVOICE_CLASS_NOT_APPLICABLE;
        }

        if ($this->isEligibleForSmallPurchaseSpecial($transaction, $taxType)) {
            return self::INVOICE_CLASS_NOT_APPLICABLE;
        }

        return $this->resolveUnderlyingInvoiceClassForTransaction($transaction, $taxType);
    }

    private function resolveUnderlyingInvoiceReasonForTransaction(Transaction $transaction, ?string $taxType): ?string
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return null;
        }

        return match ($this->resolveCounterpartyQualificationStatusForTransaction($transaction)) {
            Counterparty::QUALIFICATION_STATUS_QUALIFIED => self::INVOICE_REASON_EXPLICIT_QUALIFIED,
            Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED => self::INVOICE_REASON_EXPLICIT_NON_QUALIFIED,
            default => self::INVOICE_REASON_DEFAULT_ASSUMPTION,
        };
    }

    private function resolveInvoiceReasonForTransaction(Transaction $transaction, ?string $taxType): ?string
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return null;
        }

        if ($this->isEligibleForSmallPurchaseSpecial($transaction, $taxType)) {
            return null;
        }

        return $this->resolveUnderlyingInvoiceReasonForTransaction($transaction, $taxType);
    }

    private function resolveRulePeriodForTransaction(Transaction $transaction, ?string $taxType): ?string
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return null;
        }

        if ($this->isEligibleForSmallPurchaseSpecial($transaction, $taxType)) {
            return null;
        }

        if ($this->resolveInvoiceClassForTransaction($transaction, $taxType) !== self::INVOICE_CLASS_WITHOUT_INVOICE) {
            return null;
        }

        $transactionDate = Carbon::parse($transaction->date);

        return match (true) {
            $transactionDate->lt(Carbon::parse('2026-10-01')) => self::RULE_PERIOD_TRANSITIONAL_80,
            $transactionDate->lt(Carbon::parse('2028-10-01')) => self::RULE_PERIOD_TRANSITIONAL_70,
            $transactionDate->lt(Carbon::parse('2030-10-01')) => self::RULE_PERIOD_TRANSITIONAL_50,
            $transactionDate->lt(Carbon::parse('2031-10-01')) => self::RULE_PERIOD_TRANSITIONAL_30,
            default => self::RULE_PERIOD_NO_DEDUCTION,
        };
    }

    private function resolveCounterpartyQualificationStatusForTransaction(Transaction $transaction): ?string
    {
        $counterparty = $transaction->counterparty;

        if ($counterparty === null) {
            return null;
        }

        $effectiveDate = Carbon::parse($transaction->date);
        $events = $counterparty->relationLoaded('qualificationEvents')
            ? $counterparty->qualificationEvents
            : $counterparty->qualificationEvents()->get();

        $knownEvents = $events
            ->filter(fn ($event): bool => $event->qualification_status !== Counterparty::QUALIFICATION_STATUS_UNKNOWN)
            ->sortBy([
                ['effective_from', 'asc'],
                ['recorded_at', 'asc'],
                ['id', 'asc'],
            ])
            ->values();

        if ($knownEvents->isEmpty()) {
            return Counterparty::QUALIFICATION_STATUS_UNKNOWN;
        }

        $matchedEvent = $knownEvents
            ->filter(fn ($event): bool => $event->effective_from->lte($effectiveDate))
            ->last();

        return $matchedEvent?->qualification_status ?? $knownEvents->first()->qualification_status;
    }

    private function resolveDeductionRateForTransaction(Transaction $transaction, ?string $taxType): ?int
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return 100;
        }

        if ($this->isEligibleForSmallPurchaseSpecial($transaction, $taxType)) {
            return 100;
        }

        $invoiceClass = $this->resolveInvoiceClassForTransaction($transaction, $taxType);

        if ($invoiceClass === self::INVOICE_CLASS_WITH_INVOICE) {
            return 100;
        }

        if ($invoiceClass !== self::INVOICE_CLASS_WITHOUT_INVOICE) {
            return null;
        }

        return match ($this->resolveRulePeriodForTransaction($transaction, $taxType)) {
            self::RULE_PERIOD_TRANSITIONAL_80 => 80,
            self::RULE_PERIOD_TRANSITIONAL_70 => 70,
            self::RULE_PERIOD_TRANSITIONAL_50 => 50,
            self::RULE_PERIOD_TRANSITIONAL_30 => 30,
            self::RULE_PERIOD_NO_DEDUCTION => 0,
            default => null,
        };
    }

    private function resolveDeductionReasonForTransaction(Transaction $transaction, ?string $taxType): ?string
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return self::DEDUCTION_REASON_PRE_INVOICE_SYSTEM;
        }

        if ($this->isEligibleForSmallPurchaseSpecial($transaction, $taxType)) {
            return self::DEDUCTION_REASON_SMALL_PURCHASE_SPECIAL;
        }

        $invoiceClass = $this->resolveInvoiceClassForTransaction($transaction, $taxType);

        if ($invoiceClass === self::INVOICE_CLASS_WITH_INVOICE) {
            return self::DEDUCTION_REASON_INVOICE_CLASS_FULL_DEDUCTION;
        }

        if ($invoiceClass !== self::INVOICE_CLASS_WITHOUT_INVOICE) {
            return null;
        }

        return $this->resolveRulePeriodForTransaction($transaction, $taxType) === self::RULE_PERIOD_NO_DEDUCTION
            ? self::DEDUCTION_REASON_NO_DEDUCTION
            : self::DEDUCTION_REASON_TRANSITIONAL_MEASURE;
    }

    private function resolveTaxAmountUsedForTaxablePurchase(Transaction $transaction, ?string $taxType, int $taxAmount): ?int
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        if ($this->isBeforeInvoiceSystem($transaction)) {
            return $taxAmount;
        }

        if ($this->isEligibleForSmallPurchaseSpecial($transaction, $taxType)) {
            return $taxAmount;
        }

        $invoiceClass = $this->resolveInvoiceClassForTransaction($transaction, $taxType);

        if ($invoiceClass === self::INVOICE_CLASS_WITH_INVOICE) {
            return $taxAmount;
        }

        if ($invoiceClass !== self::INVOICE_CLASS_WITHOUT_INVOICE) {
            return null;
        }

        $deductionRate = $this->resolveDeductionRateForTransaction($transaction, $taxType);

        if ($deductionRate === null) {
            return null;
        }

        return intdiv($taxAmount * $deductionRate, 100);
    }

    private function isBeforeInvoiceSystem(Transaction $transaction): bool
    {
        return $transaction->date->lt(Carbon::parse(self::PRE_INVOICE_SYSTEM_ENDED_AT));
    }

    private function isEligibleForSmallPurchaseSpecial(Transaction $transaction, ?string $taxType): bool
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return false;
        }

        if ($this->resolveAmountClassForSmallPurchaseSpecial($transaction, $taxType)
            !== self::AMOUNT_CLASS_BELOW_TEN_THOUSAND_YEN) {
            return false;
        }

        $transactionDate = Carbon::parse($transaction->date);

        return $transactionDate->gte(Carbon::parse(self::SMALL_PURCHASE_SPECIAL_STARTED_AT))
            && $transactionDate->lt(Carbon::parse(self::SMALL_PURCHASE_SPECIAL_ENDED_AT));
    }

    private function resolveAmountClassForSmallPurchaseSpecial(Transaction $transaction, ?string $taxType): ?string
    {
        if (! $this->isTaxablePurchaseTaxType($taxType)) {
            return null;
        }

        $fixedAsset = $transaction->acquiredFixedAsset;

        if ($fixedAsset !== null && $this->resolveTaxablePurchaseGrossAmountForTransaction($transaction) === 0) {
            return $this->resolveAmountClassForFixedAsset($fixedAsset);
        }

        return $this->classifySmallPurchaseAmount(
            $this->resolveTaxablePurchaseGrossAmountForTransaction($transaction),
        );
    }

    /**
     * @return array<int, string>
     */
    private function resolveAssumptionNotesForRow(FiscalYear $fiscalYear, string $invoiceClass, ?string $deductionReason): array
    {
        if ($deductionReason === self::DEDUCTION_REASON_SMALL_PURCHASE_SPECIAL) {
            return [self::ASSUMPTION_NOTE_SMALL_PURCHASE_BUSINESS_REQUIREMENT];
        }

        if ($invoiceClass !== self::INVOICE_CLASS_WITHOUT_INVOICE) {
            return [];
        }

        if ($deductionReason !== self::DEDUCTION_REASON_TRANSITIONAL_MEASURE) {
            return [];
        }

        if ($this->resolveTransitionalAnnualCapForFiscalYear($fiscalYear) === null) {
            return [];
        }

        return [self::ASSUMPTION_NOTE_TRANSITIONAL_ANNUAL_CAP];
    }

    private function resolveTransitionalAnnualCapForRow(FiscalYear $fiscalYear, string $invoiceClass, ?string $deductionReason): ?int
    {
        if ($invoiceClass !== self::INVOICE_CLASS_WITHOUT_INVOICE) {
            return null;
        }

        if ($deductionReason !== self::DEDUCTION_REASON_TRANSITIONAL_MEASURE) {
            return null;
        }

        return $this->resolveTransitionalAnnualCapForFiscalYear($fiscalYear);
    }

    private function resolveTransitionalAnnualCapForFiscalYear(FiscalYear $fiscalYear): ?int
    {
        $taxPeriodStart = Carbon::parse($fiscalYear->start_date);

        return match (true) {
            $taxPeriodStart->lt(Carbon::parse('2024-10-01')) => null,
            $taxPeriodStart->lt(Carbon::parse('2026-10-01')) => self::TRANSITIONAL_CAP_TEN_BILLION_YEN,
            default => self::TRANSITIONAL_CAP_ONE_BILLION_YEN,
        };
    }

    private function labelForAmountClass(string $amountClass): string
    {
        return match ($amountClass) {
            self::AMOUNT_CLASS_BELOW_TEN_THOUSAND_YEN => '1万円未満',
            self::AMOUNT_CLASS_AT_OR_ABOVE_TEN_THOUSAND_YEN => '1万円以上',
            default => $amountClass,
        };
    }

    private function labelForInvoiceClass(string $invoiceClass, ?string $deductionReason): string
    {
        if ($deductionReason === self::DEDUCTION_REASON_SMALL_PURCHASE_SPECIAL) {
            return '-';
        }

        return match ($invoiceClass) {
            self::INVOICE_CLASS_NOT_APPLICABLE => '制度開始前',
            self::INVOICE_CLASS_WITH_INVOICE => 'Invoiceあり',
            self::INVOICE_CLASS_WITHOUT_INVOICE => 'Invoiceなし',
            default => $invoiceClass,
        };
    }

    private function labelForRulePeriod(?string $rulePeriod, ?string $deductionReason): ?string
    {
        if ($deductionReason === self::DEDUCTION_REASON_SMALL_PURCHASE_SPECIAL) {
            return '少額特例';
        }

        return match ($rulePeriod) {
            self::RULE_PERIOD_TRANSITIONAL_80 => '2023-10-01〜2026-09-30',
            self::RULE_PERIOD_TRANSITIONAL_70 => '2026-10-01〜2028-09-30',
            self::RULE_PERIOD_TRANSITIONAL_50 => '2028-10-01〜2030-09-30',
            self::RULE_PERIOD_TRANSITIONAL_30 => '2030-10-01〜2031-09-30',
            self::RULE_PERIOD_NO_DEDUCTION => '2031-10-01以降',
            default => null,
        };
    }

    private function sortOrderForAmountClass(string $amountClass): int
    {
        return match ($amountClass) {
            self::AMOUNT_CLASS_BELOW_TEN_THOUSAND_YEN => 10,
            self::AMOUNT_CLASS_AT_OR_ABOVE_TEN_THOUSAND_YEN => 20,
            default => 99,
        };
    }

    private function sortOrderForInvoiceClass(string $invoiceClass): int
    {
        return match ($invoiceClass) {
            self::INVOICE_CLASS_NOT_APPLICABLE => 10,
            self::INVOICE_CLASS_WITH_INVOICE => 20,
            self::INVOICE_CLASS_WITHOUT_INVOICE => 30,
            default => 99,
        };
    }

    private function sortOrderForInvoiceReason(?string $invoiceReason): int
    {
        return match ($invoiceReason) {
            null => 10,
            self::INVOICE_REASON_EXPLICIT_QUALIFIED => 20,
            self::INVOICE_REASON_DEFAULT_ASSUMPTION => 30,
            self::INVOICE_REASON_EXPLICIT_NON_QUALIFIED => 40,
            default => 99,
        };
    }

    private function sortOrderForDeductionReason(?string $deductionReason): int
    {
        return match ($deductionReason) {
            self::DEDUCTION_REASON_PRE_INVOICE_SYSTEM => 10,
            self::DEDUCTION_REASON_SMALL_PURCHASE_SPECIAL => 20,
            self::DEDUCTION_REASON_INVOICE_CLASS_FULL_DEDUCTION => 30,
            self::DEDUCTION_REASON_TRANSITIONAL_MEASURE => 40,
            self::DEDUCTION_REASON_NO_DEDUCTION => 50,
            default => 99,
        };
    }

    private function sortOrderForRulePeriod(?string $rulePeriod): int
    {
        return match ($rulePeriod) {
            null => 10,
            self::RULE_PERIOD_TRANSITIONAL_80 => 20,
            self::RULE_PERIOD_TRANSITIONAL_70 => 30,
            self::RULE_PERIOD_TRANSITIONAL_50 => 40,
            self::RULE_PERIOD_TRANSITIONAL_30 => 50,
            self::RULE_PERIOD_NO_DEDUCTION => 60,
            default => 99,
        };
    }

    private function isTaxablePurchaseTaxType(?string $taxType): bool
    {
        return in_array($taxType, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
        ], true);
    }

    private function inferFixedAssetTaxType(FixedAsset $fixedAsset): ?string
    {
        $grossAmount = (int) $fixedAsset->acquisition_cost;
        $taxAmount = (int) $fixedAsset->tax_amount;

        if ($taxAmount === 0) {
            return JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
        }

        if ($grossAmount - intdiv($grossAmount * 100, 110) === $taxAmount) {
            return JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;
        }

        if ($grossAmount - intdiv($grossAmount * 100, 108) === $taxAmount) {
            return JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8;
        }

        return JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
    }
}
