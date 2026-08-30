<?php

namespace App\Services\Soleration;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Account;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Collection;

/**
 * 1件の Transaction を利用者向けの日常語へ翻訳する (Soleration MVP)。
 *
 * MVP でサポートするパターン:
 *  - 受取済み売上: debit 単一の資金ありか (現金・口座・事業主借など) / credit 売上
 *  - 掛売上: debit 売掛金 / credit 売上
 *  - 源泉徴収付き売上: debit 資金ありか + 事業主貸/源泉徴収 / credit 売上
 *  - 支払済みの経費・仕入: debit 経費 or 仕入 / credit 単一の資金ありか
 *  - 未払・掛の経費・仕入: debit 経費 or 仕入 / credit 未払金 or 買掛金
 *  - 売掛金の回収: debit 資金ありか / credit 売掛金
 *  - 未払金・買掛金の支払: debit 未払金 or 買掛金 / credit 資金ありか
 *  - 資金移動: 収益・費用・債権債務を含まない single pair (口座間・事業主借/貸を統合)
 *  - 家事按分: 単一 credit + 2 debits (経費 + 事業主貸 の家事分)
 *
 * それ以外は汎用フォールバック文を返す (例外は投げない)。
 * サポート対象パターンは以降のリリースで段階的に追加する。
 */
class TransactionSolerator
{
    use AuthorizesBusinessUnitAccess;

    /**
     * 売掛金の Account 名。掛売上判定に使う。
     */
    private const ACCOUNTS_RECEIVABLE_ACCOUNT_NAME = '売掛金';

    /**
     * 経費・仕入で「未払」扱いになる credit 側 Account 名。
     * 未払金 = 経費の後払い / 買掛金 = 仕入の後払い。
     * 利用者向け説明ではどちらも「代金はまだ支払っていません」で表現する。
     */
    private const UNPAID_CREDIT_ACCOUNT_NAMES = ['未払金', '買掛金'];

    /**
     * 事業主貸 (owner draw) の Account 名。
     * SubAccount 名でさらに用途を分岐する:
     *   - 源泉徴収 (WITHHOLDING_SUB_ACCOUNT_NAME): 源泉徴収付き売上
     *   - それ以外: 家事按分の「家事分」
     */
    private const OWNER_DRAW_ACCOUNT_NAME = '事業主貸';

    /**
     * 源泉徴収を計上する SubAccount 名。事業主貸 (OWNER_DRAW) の下で名前一致で識別する。
     * app/Models/RecurringTransactionPlan.php や app/Services/ProposalConfirmer.php と同じ規約。
     */
    private const WITHHOLDING_SUB_ACCOUNT_NAME = '源泉徴収';

    public function solerate(Transaction $transaction, ?User $actor): SolerationResult
    {
        $this->authorizeBusinessUnitAccess($transaction, $actor);

        $transaction->loadMissing('journalEntries.subAccount.account');

        // 判定は特殊なパターンから順に。最後にフォールバックで受ける。
        // 資金移動はキャッチオール的なので、他の decode を試した後、フォールバック直前に置く。
        $summary = $this->translateRevenueWithWithholding($transaction)
            ?? $this->translateHouseholdAllocation($transaction)
            ?? $this->translateRevenueOnCredit($transaction)
            ?? $this->translateRevenueReceived($transaction)
            ?? $this->translateExpenseOnCredit($transaction)
            ?? $this->translateExpensePaid($transaction)
            ?? $this->translateReceivableSettlement($transaction)
            ?? $this->translatePayableSettlement($transaction)
            ?? $this->translateFundTransfer($transaction)
            ?? $this->fallbackSummary($transaction);

        return new SolerationResult(
            summary: $summary,
            sources: new Collection([$transaction]),
        );
    }

    /**
     * 受取済み売上: debit が単一の資金ありか / credit が売上。
     * 現金・銀行口座・事業主借など、SubAccount 名を「お金のありか」として素直に出す。
     * 売掛金 (掛売上) は除外し、専用パターンに委ねる。
     */
    private function translateRevenueReceived(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        if ($credit?->subAccount?->account?->type !== Account::TYPE_REVENUE) {
            return null;
        }

        if ($debit?->subAccount?->account?->name === self::ACCOUNTS_RECEIVABLE_ACCOUNT_NAME) {
            return null;
        }

        return __('soleration.patterns.revenue_received', [
            'amount' => $this->formatAmount($credit->gross_amount),
            'location' => $debit->subAccount->displayName(),
        ]);
    }

    /**
     * 掛売上: debit 売掛金 / credit 売上。
     * SubAccount 名は使わず、「代金はまだ受け取っていません」と固定文で表現する。
     */
    private function translateRevenueOnCredit(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        if ($debit?->subAccount?->account?->name !== self::ACCOUNTS_RECEIVABLE_ACCOUNT_NAME) {
            return null;
        }

        if ($credit?->subAccount?->account?->type !== Account::TYPE_REVENUE) {
            return null;
        }

        return __('soleration.patterns.revenue_on_credit', [
            'amount' => $this->formatAmount($credit->gross_amount),
        ]);
    }

    /**
     * 源泉徴収付き売上: credit が単一の売上、debit が2件で片方が事業主貸/源泉徴収。
     * もう片方 (資金ありか) が受取額の入金先になる。
     */
    private function translateRevenueWithWithholding(Transaction $transaction): ?string
    {
        $credits = $transaction->creditJournalEntries();
        $debits = $transaction->debitJournalEntries();

        if ($credits->count() !== 1 || $debits->count() !== 2) {
            return null;
        }

        $credit = $credits->first();

        if ($credit?->subAccount?->account?->type !== Account::TYPE_REVENUE) {
            return null;
        }

        $withholding = $debits->first(fn (JournalEntry $entry): bool => $this->isWithholdingEntry($entry));

        if ($withholding === null) {
            return null;
        }

        $receipt = $debits->first(fn (JournalEntry $entry): bool => $entry->id !== $withholding->id);

        if ($receipt === null) {
            return null;
        }

        return __('soleration.patterns.revenue_with_withholding', [
            'amount' => $this->formatAmount($credit->gross_amount),
            'withheld' => $this->formatAmount($withholding->gross_amount),
            'net' => $this->formatAmount($receipt->gross_amount),
            'location' => $receipt->subAccount->displayName(),
        ]);
    }

    private function isWithholdingEntry(JournalEntry $entry): bool
    {
        return $entry->subAccount?->account?->name === self::OWNER_DRAW_ACCOUNT_NAME
            && $entry->subAccount?->name === self::WITHHOLDING_SUB_ACCOUNT_NAME;
    }

    private function isHouseholdAllocationEntry(JournalEntry $entry): bool
    {
        return $entry->subAccount?->account?->name === self::OWNER_DRAW_ACCOUNT_NAME
            && $entry->subAccount?->name !== self::WITHHOLDING_SUB_ACCOUNT_NAME;
    }

    /**
     * 支払済みの経費・仕入: debit が経費・仕入 / credit が単一の資金ありか。
     * 未払金・買掛金 (後払い) は除外し、専用パターンに委ねる。
     */
    private function translateExpensePaid(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        if ($debit?->subAccount?->account?->type !== Account::TYPE_EXPENSE) {
            return null;
        }

        if (in_array($credit?->subAccount?->account?->name, self::UNPAID_CREDIT_ACCOUNT_NAMES, true)) {
            return null;
        }

        return __('soleration.patterns.expense_paid', [
            'item' => $debit->subAccount->displayName(),
            'amount' => $this->formatAmount($debit->gross_amount),
            'location' => $credit->subAccount->displayName(),
        ]);
    }

    /**
     * 未払・掛の経費・仕入: debit が経費・仕入 / credit が未払金 or 買掛金。
     * credit 側の SubAccount 名は使わず、「代金はまだ支払っていません」と固定文で表現する。
     */
    private function translateExpenseOnCredit(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        if ($debit?->subAccount?->account?->type !== Account::TYPE_EXPENSE) {
            return null;
        }

        if (! in_array($credit?->subAccount?->account?->name, self::UNPAID_CREDIT_ACCOUNT_NAMES, true)) {
            return null;
        }

        return __('soleration.patterns.expense_on_credit', [
            'amount' => $this->formatAmount($debit->gross_amount),
            'item' => $debit->subAccount->displayName(),
        ]);
    }

    /**
     * 売掛金の回収: debit 資金ありか / credit 売掛金。
     * credit 側の SubAccount 名は使わず、固定文で「まだ受け取ってなかった」と表現する。
     */
    private function translateReceivableSettlement(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        if ($credit?->subAccount?->account?->name !== self::ACCOUNTS_RECEIVABLE_ACCOUNT_NAME) {
            return null;
        }

        return __('soleration.patterns.receivable_settlement', [
            'amount' => $this->formatAmount($debit->gross_amount),
            'location' => $debit->subAccount->displayName(),
        ]);
    }

    /**
     * 未払金・買掛金の支払: debit 未払金 or 買掛金 / credit 資金ありか。
     * debit 側の SubAccount 名は使わず、固定文で「まだ支払っていなかった」と表現する。
     */
    private function translatePayableSettlement(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        if (! in_array($debit?->subAccount?->account?->name, self::UNPAID_CREDIT_ACCOUNT_NAMES, true)) {
            return null;
        }

        return __('soleration.patterns.payable_settlement', [
            'amount' => $this->formatAmount($credit->gross_amount),
            'location' => $credit->subAccount->displayName(),
        ]);
    }

    /**
     * 家事按分: credit 単一の支払手段 / debit ちょうど2件 (経費 + 事業主貸/家事分)。
     * 事業主貸/源泉徴収は含まない (それは源泉徴収パターン)。
     * より複雑な複合仕訳 (3+ debit) は MVP スコープ外でフォールバックに委ねる。
     */
    private function translateHouseholdAllocation(Transaction $transaction): ?string
    {
        $credits = $transaction->creditJournalEntries();
        $debits = $transaction->debitJournalEntries();

        if ($credits->count() !== 1 || $debits->count() !== 2) {
            return null;
        }

        $credit = $credits->first();

        // credit 側は支払手段 (=収益・費用ではない)。
        $creditType = $credit?->subAccount?->account?->type;
        if ($creditType === Account::TYPE_REVENUE || $creditType === Account::TYPE_EXPENSE) {
            return null;
        }

        $householdEntry = $debits->first(fn (JournalEntry $entry): bool => $this->isHouseholdAllocationEntry($entry));

        if ($householdEntry === null) {
            return null;
        }

        $expenseEntry = $debits->first(fn (JournalEntry $entry): bool => $entry->id !== $householdEntry->id);

        if ($expenseEntry?->subAccount?->account?->type !== Account::TYPE_EXPENSE) {
            return null;
        }

        return __('soleration.patterns.household_allocation', [
            'source' => $credit->subAccount->displayName(),
            'total' => $this->formatAmount($credit->gross_amount),
            'business_amount' => $this->formatAmount($expenseEntry->gross_amount),
            'item' => $expenseEntry->subAccount->displayName(),
        ]);
    }

    /**
     * 資金移動: 収益・費用を含まない single pair。
     * 口座間 (4a) / 個人→事業 (4b, credit 事業主借) / 事業→個人 (4c, debit 事業主貸) を統合。
     * debit / credit の SubAccount 名をそのまま source / destination として出す。
     */
    private function translateFundTransfer(Transaction $transaction): ?string
    {
        if (! $transaction->is_single_pair) {
            return null;
        }

        $debit = $transaction->debitJournalEntries()->first();
        $credit = $transaction->creditJournalEntries()->first();

        $debitType = $debit?->subAccount?->account?->type;
        $creditType = $credit?->subAccount?->account?->type;

        if ($debitType === Account::TYPE_REVENUE || $debitType === Account::TYPE_EXPENSE) {
            return null;
        }

        if ($creditType === Account::TYPE_REVENUE || $creditType === Account::TYPE_EXPENSE) {
            return null;
        }

        return __('soleration.patterns.fund_transfer', [
            'source' => $credit->subAccount->displayName(),
            'destination' => $debit->subAccount->displayName(),
            'amount' => $this->formatAmount($debit->gross_amount),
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
