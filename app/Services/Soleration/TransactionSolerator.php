<?php

namespace App\Services\Soleration;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Account;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * 1件の Transaction を利用者向けの日常語へ翻訳する (Soleration MVP)。
 *
 * MVP でサポートするパターン:
 *  - 現金売上: debit 現金 / credit 売上
 *
 * それ以外は汎用フォールバック文を返す (例外は投げない)。
 * サポート対象パターンは以降のリリースで段階的に追加する。
 */
class TransactionSolerator
{
    use AuthorizesBusinessUnitAccess;

    /**
     * 現金売上パターンの debit 側 Account 名。
     * SubAccount 名ではなく Account 名で判定する (SubAccount 名は
     * 「お金のありか」なので利用者が任意にリネーム可能)。
     */
    private const CASH_ACCOUNT_NAME = '現金';

    public function solerate(Transaction $transaction, ?User $actor): SolerationResult
    {
        $this->authorizeBusinessUnitAccess($transaction, $actor);

        $transaction->loadMissing('journalEntries.subAccount.account');

        $summary = $this->translateCashSale($transaction)
            ?? $this->fallbackSummary($transaction);

        return new SolerationResult(
            summary: $summary,
            sources: new Collection([$transaction]),
        );
    }

    /**
     * 単純な現金売上: debit 現金 / credit 売上。
     * 判定を通らなければ null を返し、他のパターンまたはフォールバックに委ねる。
     */
    private function translateCashSale(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        if ($debit?->subAccount?->account?->name !== self::CASH_ACCOUNT_NAME) {
            return null;
        }

        if ($credit?->subAccount?->account?->type !== Account::TYPE_REVENUE) {
            return null;
        }

        return __('soleration.patterns.cash_sale', [
            'amount' => $this->formatAmount($credit->gross_amount),
            'location' => $debit->subAccount->displayName(),
        ]);
    }

    private function fallbackSummary(Transaction $transaction): string
    {
        return __('soleration.fallback.summary', [
            'date' => $transaction->date->format('Y-m-d'),
            'amount' => $this->formatAmount($transaction->total_amount),
        ]);
    }

    private function formatAmount(int $amount): string
    {
        return number_format($amount);
    }
}
