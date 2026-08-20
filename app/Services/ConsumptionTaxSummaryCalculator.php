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
    private const PURCHASE_ACCOUNT_NAME = '仕入金額';

    /**
     * @return array{
     *     applicability: array{status: 'applicable'|'simulation_exempt'},
     *     sales: array{items: array<int, array<string, int|string|null>>},
     *     sales_tax_calculation: array{method: null, sales_tax_amount: null},
     *     purchases: array{items: array<int, array<string, int|string|null>>},
     *     expenses: array{items: array<int, array<string, int|string|null>>},
     *     fixed_assets: array{items: array<int, array<string, int|string|null>>},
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

        return [
            'applicability' => [
                'status' => $fiscalYear->is_taxable ? 'applicable' : 'simulation_exempt',
            ],
            'sales' => [
                'items' => $this->buildSalesItems($transactions),
            ],
            'sales_tax_calculation' => [
                'method' => null,
                'sales_tax_amount' => null,
            ],
            'purchases' => [
                'items' => $this->buildExpenseItems($transactions, purchasesOnly: true),
            ],
            'expenses' => [
                'items' => $this->buildExpenseItems($transactions, purchasesOnly: false),
            ],
            'fixed_assets' => [
                'items' => $this->buildFixedAssetItems($transactions),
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

                        $isPurchase = $entry->subAccount->account->name === self::PURCHASE_ACCOUNT_NAME;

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
                    'tax_type' => null,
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
            'entry_type' => $entry->type,
            'net_amount' => (int) $entry->net_amount,
            'tax_amount' => (int) ($entry->tax_amount ?? 0),
            'gross_amount' => (int) $entry->gross_amount,
            'signed_net_amount' => (int) $entry->net_amount * $sign,
            'signed_tax_amount' => (int) ($entry->tax_amount ?? 0) * $sign,
            'signed_gross_amount' => (int) $entry->gross_amount * $sign,
        ];
    }
}
