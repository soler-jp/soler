<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

/**
 * 支出の定期取引を「1論理イベント → 0..N Transaction」の形で確定する層。
 *
 * 将来 `plan_occurrences` を一等市民にしたとき (D 案) は、このクラスは
 * 「Occurrence を受け取って Transaction 群を生成する」に中身だけ差し替わり、
 * 公開 API シグネチャは維持される想定。是のため下記を守る:
 *
 *   - 返り値は常に Collection<Transaction>（単数/複数を呼び出し側に露出しない）
 *   - `is_planned` / `settled_transaction_id` は内部の実装詳細として閉じる
 *   - 入力パラメータは `payment_date` など「今回起きた事実」の語彙で受ける
 */
class RecurringExpenseRealizationService
{
    use AuthorizesBusinessUnitAccess;

    private const SPLIT_NONE = 'none';

    private const SPLIT_ACCOUNTS_PAYABLE = 'accounts_payable';

    private const SPLIT_PREPAID_EXPENSE = 'prepaid_expense';

    public function __construct(
        private readonly PlannedTransactionConfirmer $plannedTransactionConfirmer,
        private readonly TransactionRegistrar $transactionRegistrar,
    ) {}

    /**
     * 支出予定取引を実現し、生成された Transaction 群を返す。
     *
     * 現行の Plan は「支払スケジュール」のみを持ち費用計上日を持たないため、
     * planned_date をそのまま費用発生日と読み替えるのは近似である。
     * Occurrence 化後は Occurrence の accrual_date と payment_date を独立に持たせ、
     * その差異でこの分解ルールを厳密化する予定。
     */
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

        if ($plannedTransaction->is_skipped) {
            throw ValidationException::withMessages([
                'transaction' => ['スキップされた予定取引は実現できません。'],
            ]);
        }

        $plan = $plannedTransaction->recurringTransactionPlan;

        if (! $plan instanceof RecurringTransactionPlan || $plan->type !== RecurringTransactionPlan::TYPE_EXPENSE) {
            throw ValidationException::withMessages([
                'transaction' => ['支出の予定取引のみ実現できます。'],
            ]);
        }

        $validator = Validator::make($input, [
            'amount' => ['required', 'integer', 'min:1'],
            'payment_date' => ['required', 'date'],
            'payment_sub_account_id' => ['required', $plan->businessUnit->subAccountExistsRule()],
            'business_ratio' => ['nullable', 'integer', 'min:1', 'max:100'],
            'tax_type' => ['nullable', 'string'],
        ]);

        $validated = $validator->validate();

        $paymentDate = Carbon::parse($validated['payment_date']);
        $plannedDate = $plannedTransaction->date?->copy();

        if ($plannedDate === null) {
            throw ValidationException::withMessages([
                'transaction' => ['予定取引の日付が見つかりません。'],
            ]);
        }

        $splitMode = $this->resolveSplitMode($plan, $plannedDate, $paymentDate);

        return match ($splitMode) {
            self::SPLIT_ACCOUNTS_PAYABLE => $this->realizeWithAccrualAccount(
                $plannedTransaction,
                $plan,
                $validated,
                $plannedDate,
                $paymentDate,
                $actor,
                accrualAccountName: '未払金',
            ),
            self::SPLIT_PREPAID_EXPENSE => $this->realizeWithAccrualAccount(
                $plannedTransaction,
                $plan,
                $validated,
                $plannedDate,
                $paymentDate,
                $actor,
                accrualAccountName: '前払金',
            ),
            default => collect([
                $this->realizeAsSingle(
                    $plannedTransaction,
                    $plan,
                    $validated,
                    $paymentDate,
                    $actor,
                ),
            ]),
        };
    }

    /**
     * 分解方針を判定する。
     *
     *   - payment_date が planned_date の年月より後 → 未払金経由（費用計上 → 後日支払）
     *   - payment_date が planned_date の年月より前 → 前払金経由（先払 → 費用計上）
     *   - 同月内、または yearly interval → 分解しない
     *
     * 現状は Plan の planned_date（＝支払予定日）と payment_date の年月比較で近似。
     * Occurrence 化後は Occurrence.accrual_date と Occurrence.payment_date の
     * 差異を根拠にする（Plan 由来ではなく Occurrence 自身の属性で判定する）。
     */
    private function resolveSplitMode(
        RecurringTransactionPlan $plan,
        Carbon $plannedDate,
        Carbon $paymentDate,
    ): string {
        if ($plan->interval === 'yearly') {
            return self::SPLIT_NONE;
        }

        $paymentYm = $paymentDate->year * 12 + $paymentDate->month;
        $plannedYm = $plannedDate->year * 12 + $plannedDate->month;

        if ($paymentYm > $plannedYm) {
            return self::SPLIT_ACCOUNTS_PAYABLE;
        }

        if ($paymentYm < $plannedYm) {
            return self::SPLIT_PREPAID_EXPENSE;
        }

        return self::SPLIT_NONE;
    }

    private function realizeAsSingle(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        array $validated,
        Carbon $paymentDate,
        User $actor,
    ): Transaction {
        $overrides = [
            'date' => $paymentDate->toDateString(),
            'amount' => (int) $validated['amount'],
            'credit_sub_account_id' => (int) $validated['payment_sub_account_id'],
        ];

        if (array_key_exists('business_ratio', $validated) && $validated['business_ratio'] !== null) {
            $overrides['business_ratio'] = (int) $validated['business_ratio'];
        }

        if (array_key_exists('tax_type', $validated) && $validated['tax_type'] !== null) {
            $overrides['tax_type'] = $validated['tax_type'];
        }

        $confirmed = $plan->confirmTransaction($plannedTransaction->getKey(), $overrides, $actor);

        if ($confirmed === null) {
            throw ValidationException::withMessages([
                'transaction' => ['予定取引の確定に失敗しました。'],
            ]);
        }

        return $confirmed;
    }

    /**
     * 経過勘定（未払金 or 前払金）を挟んで、費用計上と支払を別 Transaction に分ける。
     *
     * どちらの方向でも構造は対称:
     *   - 費用計上 tx (planned_date): 借方 費用 / 貸方 経過勘定  … Plan と紐付く側
     *   - 決済 tx  (payment_date):    借方 経過勘定 / 貸方 支払元  … settled_transaction_id で紐付く追加 tx
     */
    private function realizeWithAccrualAccount(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        array $validated,
        Carbon $plannedDate,
        Carbon $paymentDate,
        User $actor,
        string $accrualAccountName,
    ): Collection {
        return DB::transaction(function () use (
            $plannedTransaction,
            $plan,
            $validated,
            $plannedDate,
            $paymentDate,
            $actor,
            $accrualAccountName,
        ): Collection {
            $accrualSubAccount = $plan->businessUnit->getSubAccountByName($accrualAccountName, $accrualAccountName);

            if ($accrualSubAccount === null) {
                throw ValidationException::withMessages([
                    'payment_sub_account_id' => [sprintf('%sの補助科目が見つかりません。', $accrualAccountName)],
                ]);
            }

            $grossAmount = (int) $validated['amount'];
            $businessRatio = array_key_exists('business_ratio', $validated) && $validated['business_ratio'] !== null
                ? (int) $validated['business_ratio']
                : $plan->business_ratio;
            $taxType = $validated['tax_type'] ?? $plan->defaultTaxType();

            $expenseDebitEntry = [
                'sub_account_id' => $plan->debit_sub_account_id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $grossAmount,
                'tax_type' => $taxType,
            ];

            if ($businessRatio !== null) {
                $expenseDebitEntry['business_ratio'] = $businessRatio;
            }

            $expenseEntries = [
                $expenseDebitEntry,
                [
                    'sub_account_id' => $accrualSubAccount->id,
                    'type' => JournalEntry::TYPE_CREDIT,
                    'gross_amount' => $grossAmount,
                    'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                ],
            ];

            $confirmedExpenseTransaction = $this->plannedTransactionConfirmer->confirm(
                $plannedTransaction,
                $actor,
                $this->transactionRegistrar->buildPlannedTransactionData($plannedTransaction, [
                    'date' => $plannedDate->toDateString(),
                    'amount' => $grossAmount,
                ]),
                $expenseEntries,
            );

            $settlementFiscalYear = $this->resolveFiscalYearForDate(
                $confirmedExpenseTransaction,
                $paymentDate,
            );

            $settlementEntries = [
                [
                    'sub_account_id' => $accrualSubAccount->id,
                    'type' => JournalEntry::TYPE_DEBIT,
                    'gross_amount' => $grossAmount,
                    'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                ],
                [
                    'sub_account_id' => (int) $validated['payment_sub_account_id'],
                    'type' => JournalEntry::TYPE_CREDIT,
                    'gross_amount' => $grossAmount,
                    'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                ],
            ];

            $settlementTransaction = $this->transactionRegistrar->register(
                $settlementFiscalYear,
                [
                    'date' => $paymentDate->toDateString(),
                    'description' => $confirmedExpenseTransaction->description,
                    'counterparty_id' => $confirmedExpenseTransaction->counterparty_id,
                    'settled_transaction_id' => $confirmedExpenseTransaction->id,
                    'is_planned' => $paymentDate->copy()->startOfDay()->gt(now()->startOfDay()),
                    'created_by' => $actor->id,
                ],
                $settlementEntries,
                $actor,
            );

            return collect([
                $confirmedExpenseTransaction,
                $settlementTransaction,
            ]);
        }, attempts: 5);
    }

    private function resolveFiscalYearForDate(Transaction $expenseTransaction, Carbon $date): FiscalYear
    {
        $expenseFiscalYear = $expenseTransaction->fiscalYear;

        if ($expenseFiscalYear === null) {
            throw ValidationException::withMessages([
                'payment_date' => ['費用計上取引の会計年度が見つかりません。'],
            ]);
        }

        $target = $date->copy()->startOfDay();
        $start = Carbon::parse($expenseFiscalYear->start_date)->startOfDay();
        $end = Carbon::parse($expenseFiscalYear->end_date)->startOfDay();

        if ($target->gte($start) && $target->lte($end)) {
            return $expenseFiscalYear;
        }

        $businessUnit = $expenseFiscalYear->businessUnit;

        $fiscalYear = $businessUnit?->fiscalYears()
            ->whereDate('start_date', '<=', $target->toDateString())
            ->whereDate('end_date', '>=', $target->toDateString())
            ->first();

        if ($fiscalYear === null) {
            throw ValidationException::withMessages([
                'payment_date' => ['支払日に対応する会計年度が見つかりません。'],
            ]);
        }

        return $fiscalYear;
    }
}
