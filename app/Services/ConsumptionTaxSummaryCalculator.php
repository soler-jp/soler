<?php

namespace App\Services;

use App\Concerns\SkipActorGuard;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Transaction;
use Illuminate\Support\Collection;

#[SkipActorGuard('read-only な消費税サマリ計算。呼び出し側で FiscalYear を actor でガードする前提。')]
class ConsumptionTaxSummaryCalculator
{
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
     *     sales_tax_calculation: array{method: null, sales_tax_amount: null},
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
     *         general: null,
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

        return [
            'applicability' => [
                'status' => $fiscalYear->is_taxable ? 'applicable' : 'simulation_exempt',
            ],
            'sales' => [
                'items' => $salesItems,
                'summary' => $this->buildSalesSummary($salesItems),
            ],
            'sales_tax_calculation' => [
                'method' => null,
                'sales_tax_amount' => null,
            ],
            'purchases' => [
                'items' => $purchaseItems,
                'matrix' => $this->buildInputTaxMatrix($purchaseItems),
            ],
            'expenses' => [
                'items' => $expenseItems,
                'matrix' => $this->buildInputTaxMatrix($expenseItems),
            ],
            'fixed_assets' => [
                'items' => $fixedAssetItems,
                'matrix' => $this->buildInputTaxMatrix($fixedAssetItems),
            ],
            'payment_calculations' => [
                'general' => null,
                'simplified' => null,
                'two_tenths' => null,
                'three_tenths' => null,
            ],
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

                return [
                    'category' => 'fixed_asset',
                    'transaction_id' => (int) $transaction->id,
                    'fixed_asset_id' => (int) $fixedAsset->id,
                    'journal_entry_id' => null,
                    'date' => $transaction->date->format('Y-m-d'),
                    'description' => $transaction->description,
                    'account_name' => $fixedAsset->account->name,
                    'tax_type' => $this->inferFixedAssetTaxType($fixedAsset),
                    'amount_class' => $this->resolveAmountClassForFixedAsset($fixedAsset),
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
    private function buildInputTaxMatrix(array $items): array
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
            'rows' => [
                self::AMOUNT_CLASS_BELOW_TEN_THOUSAND_YEN => $this->buildAmountClassRow(
                    $collection,
                    self::AMOUNT_CLASS_BELOW_TEN_THOUSAND_YEN,
                    '1万円未満',
                ),
                self::AMOUNT_CLASS_AT_OR_ABOVE_TEN_THOUSAND_YEN => $this->buildAmountClassRow(
                    $collection,
                    self::AMOUNT_CLASS_AT_OR_ABOVE_TEN_THOUSAND_YEN,
                    '1万円以上',
                ),
            ],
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
    private function sumTaxByTaxTypes(Collection $items, array $taxTypes): int
    {
        return (int) $items
            ->filter(fn (array $item): bool => in_array($item['tax_type'], $taxTypes, true))
            ->sum(fn (array $item): int => (int) ($item['signed_tax_amount'] ?? 0));
    }

    /**
     * @param  Collection<int, array<string, int|string|null>>  $items
     * @return array<string, mixed>
     */
    private function buildAmountClassRow(Collection $items, string $amountClass, string $label): array
    {
        $rowItems = $items
            ->filter(fn (array $item): bool => $item['amount_class'] === $amountClass)
            ->filter(fn (array $item): bool => $this->isTaxablePurchaseTaxType($item['tax_type']));

        $standardRateGross = $this->sumGrossByTaxTypes($rowItems, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
        ]);
        $standardRateTax = $this->sumTaxByTaxTypes($rowItems, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
        ]);
        $reducedRateGross = $this->sumGrossByTaxTypes($rowItems, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
        ]);
        $reducedRateTax = $this->sumTaxByTaxTypes($rowItems, [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
        ]);

        return [
            'label' => $label,
            'amount_class' => $amountClass,
            'invoice_class' => null,
            'invoice_reason' => null,
            'rule_period' => null,
            'deduction_rate' => null,
            'deduction_reason' => null,
            'assumption_notes' => [],
            'standard_rate' => [
                'gross_amount' => $standardRateGross,
                'tax_amount' => $standardRateTax,
                'tax_amount_used' => null,
            ],
            'reduced_rate' => [
                'gross_amount' => $reducedRateGross,
                'tax_amount' => $reducedRateTax,
                'tax_amount_used' => null,
            ],
            'gross_total' => (int) $rowItems->sum(fn (array $item): int => (int) ($item['signed_gross_amount'] ?? 0)),
        ];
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
