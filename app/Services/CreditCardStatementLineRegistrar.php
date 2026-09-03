<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Counterparty;
use App\Models\CreditCard;
use App\Models\CreditCardStatementLine;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CreditCardStatementLineRegistrar
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        private readonly TransactionRegistrar $transactionRegistrar,
        private readonly RecurringExpenseRealizationService $recurringExpenseRealizationService,
        private readonly CounterpartyAliasSuggester $aliasSuggester,
    ) {}

    public function register(CreditCardStatementLine $line, User $actor, array $attributes): Transaction
    {
        $validated = $this->validateRegisterAttributes($attributes);

        return DB::transaction(function () use ($line, $actor, $validated): Transaction {
            $lockedLine = CreditCardStatementLine::query()
                ->with(['statement.creditCard.businessUnit', 'importBatch'])
                ->lockForUpdate()
                ->findOrFail($line->getKey());

            $this->authorizeActor($lockedLine, $actor);
            $this->ensureLineCanBeRegistered($lockedLine);

            $transactionDate = $this->resolveTransactionDate($lockedLine);
            $fiscalYear = $this->resolveFiscalYear($lockedLine, $transactionDate);

            $transaction = $this->transactionRegistrar->register(
                $fiscalYear,
                $this->buildTransactionData($lockedLine, $actor, $validated, $transactionDate),
                $this->buildJournalEntriesData($lockedLine, $validated),
                $actor,
            );

            $lockedLine->forceFill([
                'transaction_id' => $transaction->id,
                'status' => CreditCardStatementLine::STATUS_REGISTERED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'memo' => $validated['memo'] ?? $lockedLine->memo,
            ])->save();

            $this->learnCounterpartyAlias($lockedLine, $transaction, $actor);

            return $transaction->fresh(['journalEntries', 'creditCardStatementLines', 'fiscalYear', 'counterparty']);
        }, attempts: 5);
    }

    public function registerAsRecurring(
        CreditCardStatementLine $line,
        Transaction $plannedTransaction,
        User $actor,
        array $attributes,
    ): Transaction {
        $validated = $this->validateRegisterAsRecurringAttributes($attributes);

        return DB::transaction(function () use ($line, $plannedTransaction, $actor, $validated): Transaction {
            $lockedLine = CreditCardStatementLine::query()
                ->with(['statement.creditCard.businessUnit', 'importBatch'])
                ->lockForUpdate()
                ->findOrFail($line->getKey());

            $this->authorizeActor($lockedLine, $actor);
            $this->ensureLineCanBeRegistered($lockedLine);

            $freshPlanned = Transaction::query()
                ->with('recurringTransactionPlan', 'fiscalYear')
                ->find($plannedTransaction->getKey());

            $plan = $freshPlanned?->recurringTransactionPlan;

            if (! $freshPlanned || ! $plan instanceof RecurringTransactionPlan) {
                throw ValidationException::withMessages([
                    'planned_transaction' => ['選択した予定取引が見つかりません。'],
                ]);
            }

            $this->ensurePlanCompatible($lockedLine, $plan);
            $this->ensurePlannedTransactionSelectable($lockedLine, $freshPlanned);

            $transactionDate = $this->resolveTransactionDate($lockedLine);
            $creditCard = $lockedLine->statement->creditCard;
            $creditSubAccountId = $creditCard->defaultCreditSubAccountId();

            // Personal card は「オーナー立替 = 事業主借」なので、月ズレを経過勘定で吸収する
            // 意味がある（未払金/前払金 経由で事業体が業者に持つ債権債務を表現）。
            // Business card は貸方がすでに未払金(カード会社)で債権債務化されているため、
            // 未払金デフォルトを挟むと二段未払金になり冗長。旧経路を維持する。
            $linkedTransaction = $creditCard->ownership_type === CreditCard::OWNERSHIP_TYPE_PERSONAL
                ? $this->registerAsRecurringForPersonalCard(
                    $freshPlanned,
                    $lockedLine,
                    $transactionDate,
                    (int) $creditSubAccountId,
                    $validated,
                    $actor,
                )
                : $this->registerAsRecurringForBusinessCard(
                    $freshPlanned,
                    $plan,
                    $lockedLine,
                    $transactionDate,
                    $creditSubAccountId,
                    $validated,
                    $actor,
                );

            $lockedLine->forceFill([
                'transaction_id' => $linkedTransaction->id,
                'status' => CreditCardStatementLine::STATUS_REGISTERED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
                'memo' => $validated['memo'] ?? $lockedLine->memo,
            ])->save();

            $this->learnCounterpartyAlias($lockedLine, $linkedTransaction, $actor);

            return $linkedTransaction->fresh(['journalEntries', 'creditCardStatementLines', 'fiscalYear', 'counterparty']);
        }, attempts: 5);
    }

    private function registerAsRecurringForBusinessCard(
        Transaction $plannedTransaction,
        RecurringTransactionPlan $plan,
        CreditCardStatementLine $line,
        Carbon $transactionDate,
        ?int $creditSubAccountId,
        array $validated,
        User $actor,
    ): Transaction {
        $overrides = [
            'date' => $transactionDate->toDateString(),
            'amount' => (int) $line->amount,
            'credit_sub_account_id' => $creditSubAccountId,
        ];

        if (($validated['tax_type'] ?? null) !== null) {
            $overrides['tax_type'] = $validated['tax_type'];
        }

        if (($validated['business_ratio'] ?? null) !== null) {
            $overrides['business_ratio'] = (int) $validated['business_ratio'];
        }

        $confirmed = $plan->confirmTransaction($plannedTransaction->getKey(), $overrides, $actor);

        if ($confirmed === null) {
            throw ValidationException::withMessages([
                'planned_transaction' => ['予定取引の確定に失敗しました。'],
            ]);
        }

        return $confirmed;
    }

    /**
     * Personal card は月ズレを RecurringExpenseRealizationService に委譲して
     * 前払金/未払金 経由の 2 本仕訳に分解する。明細行が示す「オーナーが実際に支払った日」の
     * Transaction を明細と紐付ける。
     */
    private function registerAsRecurringForPersonalCard(
        Transaction $plannedTransaction,
        CreditCardStatementLine $line,
        Carbon $transactionDate,
        int $paymentSubAccountId,
        array $validated,
        User $actor,
    ): Transaction {
        $serviceInput = [
            'amount' => (int) $line->amount,
            'payment_date' => $transactionDate->toDateString(),
            'payment_sub_account_id' => $paymentSubAccountId,
        ];

        if (($validated['tax_type'] ?? null) !== null) {
            $serviceInput['tax_type'] = $validated['tax_type'];
        }

        if (($validated['business_ratio'] ?? null) !== null) {
            $serviceInput['business_ratio'] = (int) $validated['business_ratio'];
        }

        $realized = $this->recurringExpenseRealizationService->realize(
            $plannedTransaction,
            $serviceInput,
            $actor,
        );

        // 単一 tx の場合は 1 本目、月ズレで 2 本に分かれた場合は明細行日付の tx
        // （= 決済/支払 tx = last() = payment_date の tx）を明細に紐付ける。
        return $realized->last();
    }

    /**
     * TODO: 取消後、対応する予定取引を再選択できるようにする。
     * 現状 deactivate() は is_active=false にするだけで is_planned=true には戻さないため、
     * 一度確定→取消した予定取引は ensurePlannedTransactionSelectable() で弾かれ再登録できない。
     * これは分解ケース (personal card + 月ズレ) 固有ではなく、単一 tx のケースでも同じ挙動。
     * 「取消 = 予定状態に復元」を実装するなら、期首時点の journal_entries 生成ロジックを
     * Plan から再構築する必要があるので、Occurrence 化と合わせて対応するのが自然。
     */
    public function cancelRegistration(CreditCardStatementLine $line, User $actor, ?string $reason = null): void
    {
        DB::transaction(function () use ($line, $actor, $reason): void {
            $lockedLine = CreditCardStatementLine::query()
                ->with(['statement.creditCard.businessUnit', 'transaction.fiscalYear'])
                ->lockForUpdate()
                ->findOrFail($line->getKey());

            $this->authorizeActor($lockedLine, $actor);
            $this->ensureLineCanBeCancelled($lockedLine);

            $cancelReason = $this->normalizeOptionalString($reason) ?? 'クレジットカード明細の登録取消';

            $linkedTransaction = $lockedLine->transaction;

            // Personal card + 月ズレの分解で 2 本になった場合、明細に紐づくのは決済側 tx で、
            // 対応する費用計上 tx が settled_transaction_id で結ばれている。片方だけ deactivate
            // すると費用が帳簿に残るので、settled 側も一緒に無効化する。
            $settledTransaction = $linkedTransaction->settled_transaction_id !== null
                ? Transaction::query()->find($linkedTransaction->settled_transaction_id)
                : null;

            $linkedTransaction->deactivate($actor, $cancelReason);

            if ($settledTransaction !== null) {
                $settledTransaction->deactivate($actor, $cancelReason);
            }

            $payload = [
                'transaction_id' => null,
                'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
                'reviewed_by' => $actor->id,
                'reviewed_at' => now(),
            ];

            if ($reason !== null) {
                $payload['memo'] = $cancelReason;
            }

            $lockedLine->forceFill($payload)->save();
        }, attempts: 5);
    }

    /**
     * @param  array<string, mixed>  $attributes
     * @return array<string, mixed>
     */
    protected function validateRegisterAttributes(array $attributes): array
    {
        return Validator::make($attributes, [
            'debit_sub_account_id' => ['required', 'exists:sub_accounts,id'],
            'tax_type' => ['nullable', 'string', 'max:255'],
            'business_ratio' => ['nullable', 'integer', 'min:1', 'max:100'],
            'description' => ['nullable', 'string', 'max:255'],
            'remarks' => ['nullable', 'string'],
            'memo' => ['nullable', 'string'],
            'counterparty_id' => ['nullable', 'exists:counterparties,id'],
            'counterparty_name' => ['nullable', 'string', 'max:255'],
        ], [], [
            'debit_sub_account_id' => '借方補助科目',
            'tax_type' => '消費税区分',
            'business_ratio' => '事業割合',
            'description' => '摘要',
            'remarks' => '備考',
            'memo' => 'メモ',
            'counterparty_id' => '取引先',
            'counterparty_name' => '取引先名',
        ])->validate();
    }

    protected function validateRegisterAsRecurringAttributes(array $attributes): array
    {
        return Validator::make($attributes, [
            'tax_type' => ['nullable', 'string', 'max:255'],
            'business_ratio' => ['nullable', 'integer', 'min:1', 'max:100'],
            'memo' => ['nullable', 'string'],
        ], [], [
            'tax_type' => '消費税区分',
            'business_ratio' => '事業割合',
            'memo' => 'メモ',
        ])->validate();
    }

    protected function ensurePlannedTransactionSelectable(CreditCardStatementLine $line, Transaction $plannedTransaction): void
    {
        if (! $plannedTransaction->is_active || ! $plannedTransaction->is_planned) {
            throw ValidationException::withMessages([
                'planned_transaction' => ['選択した予定取引はすでに確定済みか無効化されています。'],
            ]);
        }

        if ($plannedTransaction->is_skipped) {
            throw ValidationException::withMessages([
                'planned_transaction' => ['選択した予定取引はスキップされています。'],
            ]);
        }

        $fiscalYear = $plannedTransaction->fiscalYear;
        $usedOn = $line->used_on;

        if ($fiscalYear === null || $usedOn === null) {
            return;
        }

        $usedOnDate = Carbon::parse($usedOn)->startOfDay();
        $start = Carbon::parse($fiscalYear->start_date)->startOfDay();
        $end = Carbon::parse($fiscalYear->end_date)->endOfDay();

        if (! $usedOnDate->betweenIncluded($start, $end)) {
            throw ValidationException::withMessages([
                'planned_transaction' => ['選択した予定取引は、この明細の会計年度に属していません。'],
            ]);
        }
    }

    protected function ensurePlanCompatible(CreditCardStatementLine $line, RecurringTransactionPlan $plan): void
    {
        $lineBusinessUnitId = $line->statement?->creditCard?->business_unit_id;

        if ($lineBusinessUnitId === null || $plan->business_unit_id !== $lineBusinessUnitId) {
            throw ValidationException::withMessages([
                'plan' => ['選択中の事業体に属する定期取引を指定してください。'],
            ]);
        }

        if ($plan->type !== RecurringTransactionPlan::TYPE_EXPENSE) {
            throw ValidationException::withMessages([
                'plan' => ['支出の定期取引だけをクレジット明細に紐付けできます。'],
            ]);
        }

        if (! $plan->is_active) {
            throw ValidationException::withMessages([
                'plan' => ['無効化された定期取引は使用できません。'],
            ]);
        }
    }

    protected function authorizeActor(CreditCardStatementLine $line, User $actor): void
    {
        $this->authorizeBusinessUnitAccess(
            $line,
            $actor,
            'このクレジットカード明細を操作する権限がありません。',
        );
    }

    protected function ensureLineCanBeRegistered(CreditCardStatementLine $line): void
    {
        if (! $line->is_active) {
            throw ValidationException::withMessages([
                'line' => ['無効化された明細行は登録できません。'],
            ]);
        }

        if ($line->status !== CreditCardStatementLine::STATUS_UNREVIEWED) {
            throw ValidationException::withMessages([
                'line' => ['未レビューの明細行だけを登録できます。'],
            ]);
        }

        if ($line->transaction_id !== null) {
            throw ValidationException::withMessages([
                'line' => ['この明細行にはすでに取引が紐づいています。'],
            ]);
        }

        if ($line->credit_card_import_batch_id === null || $line->importBatch === null) {
            throw ValidationException::withMessages([
                'line' => ['取込バッチに紐づかない明細行は登録できません。'],
            ]);
        }

        if (! $line->importBatch->is_active) {
            throw ValidationException::withMessages([
                'line' => ['無効化された取込バッチの明細行は登録できません。'],
            ]);
        }

        if ($line->amount <= 0) {
            throw ValidationException::withMessages([
                'line' => ['0円以下の明細行は登録できません。'],
            ]);
        }

        if ($line->statement?->creditCard?->defaultCreditSubAccountId() === null) {
            throw ValidationException::withMessages([
                'credit_card' => ['クレジットカードの貸方補助科目が設定されていません。'],
            ]);
        }
    }

    protected function ensureLineCanBeCancelled(CreditCardStatementLine $line): void
    {
        if (! $line->is_active) {
            throw ValidationException::withMessages([
                'line' => ['無効化された明細行は登録取消できません。'],
            ]);
        }

        if ($line->status !== CreditCardStatementLine::STATUS_REGISTERED) {
            throw ValidationException::withMessages([
                'line' => ['登録済みの明細行だけを登録取消できます。'],
            ]);
        }

        if ($line->transaction_id === null || $line->transaction === null) {
            throw ValidationException::withMessages([
                'line' => ['紐づく取引が存在しません。'],
            ]);
        }

        if ($line->credit_card_import_batch_id === null) {
            throw ValidationException::withMessages([
                'line' => ['取込バッチに紐づかない明細行は登録取消できません。'],
            ]);
        }
    }

    protected function resolveTransactionDate(CreditCardStatementLine $line): Carbon
    {
        $date = $line->used_on;

        if ($date === null) {
            throw ValidationException::withMessages([
                'date' => ['利用日が設定された明細行だけを登録できます。'],
            ]);
        }

        return Carbon::parse($date)->startOfDay();
    }

    protected function resolveFiscalYear(CreditCardStatementLine $line, Carbon $transactionDate): FiscalYear
    {
        $businessUnit = $line->statement?->creditCard?->businessUnit;

        $fiscalYear = $businessUnit === null
            ? null
            : FiscalYear::findForDate($businessUnit, $transactionDate);

        if ($fiscalYear === null) {
            throw ValidationException::withMessages([
                'date' => ['取引日に対応する会計年度が見つかりません。'],
            ]);
        }

        if ($fiscalYear->is_closed) {
            throw ValidationException::withMessages([
                'date' => ['決算済みの会計年度に属する明細行は登録できません。'],
            ]);
        }

        return $fiscalYear;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<string, mixed>
     */
    protected function buildTransactionData(
        CreditCardStatementLine $line,
        User $user,
        array $validated,
        Carbon $transactionDate,
    ): array {
        $description = $this->normalizeOptionalString($validated['description'] ?? null)
            ?? $this->normalizeOptionalString($line->merchant_name)
            ?? $this->normalizeOptionalString($line->description);

        if ($description === null) {
            throw ValidationException::withMessages([
                'description' => ['摘要を決定できません。'],
            ]);
        }

        $transactionData = [
            'date' => $transactionDate->toDateString(),
            'description' => $description,
            'remarks' => $this->normalizeOptionalString($validated['remarks'] ?? null) ?? $this->buildDefaultRemarks($line),
            'created_by' => $user->id,
            'credit_card_import_batch_id' => $line->credit_card_import_batch_id,
        ];

        $counterpartyId = $validated['counterparty_id'] ?? null;
        $counterpartyName = $this->normalizeOptionalString($validated['counterparty_name'] ?? null);

        if ($counterpartyId !== null) {
            $transactionData['counterparty_id'] = $counterpartyId;
        } elseif ($counterpartyName !== null) {
            $transactionData['counterparty_name'] = $counterpartyName;
        }

        return $transactionData;
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<int, array<string, mixed>>
     */
    protected function buildJournalEntriesData(CreditCardStatementLine $line, array $validated): array
    {
        $creditSubAccountId = $line->statement->creditCard->defaultCreditSubAccountId();

        $debitEntry = [
            'sub_account_id' => (int) $validated['debit_sub_account_id'],
            'type' => JournalEntry::TYPE_DEBIT,
            'gross_amount' => (int) $line->amount,
            'tax_type' => $validated['tax_type'] ?? null,
        ];

        if (($validated['business_ratio'] ?? null) !== null) {
            $debitEntry['business_ratio'] = (int) $validated['business_ratio'];
        }

        return [
            $debitEntry,
            [
                'sub_account_id' => $creditSubAccountId,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => (int) $line->amount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ];
    }

    protected function buildDefaultRemarks(CreditCardStatementLine $line): ?string
    {
        $parts = [];

        $merchantName = $this->normalizeOptionalString($line->merchant_name);
        $description = $this->normalizeOptionalString($line->description);

        if ($merchantName !== null) {
            $parts[] = 'カード明細: '.$merchantName;
        }

        if ($description !== null && $description !== $merchantName) {
            $parts[] = '元摘要: '.$description;
        }

        return empty($parts) ? null : implode(' / ', $parts);
    }

    protected function normalizeOptionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }

    /**
     * 明細行に対して確定した Transaction が Counterparty を持っていれば、
     * 次回同じ merchant が来たときに自動でサジェストされるよう alias を学習する。
     *
     * Counterparty が未設定の Transaction はスキップする (学習対象なし)。
     * 学習呼び出しは DB transaction 内で行うため、失敗すれば登録全体が rollback される。
     */
    protected function learnCounterpartyAlias(
        CreditCardStatementLine $line,
        Transaction $transaction,
        User $actor,
    ): void {
        if ($transaction->counterparty_id === null) {
            return;
        }

        $counterparty = Counterparty::query()->find($transaction->counterparty_id);

        if ($counterparty === null) {
            return;
        }

        $this->aliasSuggester->learn($line, $counterparty, $actor);
    }
}
