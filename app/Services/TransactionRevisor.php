<?php

namespace App\Services;

use App\Auditing\AuditChanges;
use App\Auditing\AuditContext;
use App\Auditing\AuditEvent;
use App\Auditing\AuditTarget;
use App\Auditing\AuditTargetRole;
use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class TransactionRevisor
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        public TransactionRegistrar $transactionRegistrar
    ) {}

    /**
     * @param  bool  $bypassServiceLock  true の場合、Transaction::serviceLockedReason (取得仕訳・
     *                                   固定資産期首仕訳などの「専用サービス経由のみ変更可」ロック) を
     *                                   スキップする。ドメインサービス内部の revise 呼び出しでのみ true を渡す。
     */
    public function revise(Transaction $transaction, User $user, array $data, bool $bypassServiceLock = false): Transaction
    {
        $this->authorizeBusinessUnitAccess($transaction, $user, 'この取引を修正する権限がありません。');

        $validated = $this->validateRevisionPayload($data);
        $transactionOverrides = $validated['transaction'] ?? [];

        return DB::transaction(function () use ($transaction, $user, $transactionOverrides, $validated, $bypassServiceLock) {
            return $this->reviseLockedTransaction(
                $this->lockTransactionForRevision($transaction),
                $user,
                $transactionOverrides,
                $validated['journal_entries'],
                $bypassServiceLock,
            );
        }, attempts: 5);
    }

    public function reviseSinglePair(Transaction $transaction, User $user, array $data): Transaction
    {
        $this->authorizeBusinessUnitAccess($transaction, $user, 'この取引を修正する権限がありません。');

        $validated = $this->validateSinglePairRevisionPayload($data);

        return DB::transaction(function () use ($transaction, $user, $validated) {
            $lockedTransaction = $this->lockTransactionForRevision($transaction);
            [$debitEntry, $creditEntry] = $this->resolveSinglePairEntries($lockedTransaction);

            return $this->reviseLockedTransaction(
                $lockedTransaction,
                $user,
                $validated,
                $this->buildSinglePairJournalEntries($debitEntry, $creditEntry, $validated),
            );
        }, attempts: 5);
    }

    protected function ensureTransactionCanBeRevised(Transaction $transaction, bool $bypassServiceLock = false): void
    {
        $reason = $bypassServiceLock
            ? $transaction->baseRevisionBlockedReason()
            : $transaction->revisionBlockedReason();

        if ($reason === null) {
            return;
        }

        // 決算済み年度はフォームに載せたいので ValidationException、
        // それ以外はドメイン禁則として InvalidArgumentException を投げる。
        if ($transaction->fiscalYear?->is_closed) {
            throw ValidationException::withMessages([
                'transaction' => [$reason],
            ]);
        }

        throw new \InvalidArgumentException($reason);
    }

    protected function validateRevisionPayload(array $data): array
    {
        // Validator::validate() は「ルールを設定したキー」しか返さないため、
        // buildRevisedTransactionData() に渡したい override 系フィールドは
        // sometimes で明示的にホワイトリスト化する必要がある。
        // journal_entries の各行は Registrar 側で個別に validate されるので
        // ここでは配列であることのみ担保する。
        return Validator::make(
            $data,
            [
                'transaction.revision_reason' => ['required', 'string', 'max:255'],
                'transaction.date' => ['sometimes', 'nullable', 'date'],
                'transaction.description' => ['sometimes', 'nullable', 'string', 'max:255'],
                'transaction.counterparty_id' => ['sometimes', 'nullable', 'integer'],
                'transaction.counterparty_name' => ['sometimes', 'nullable', 'string', 'max:255'],
                'journal_entries' => ['required', 'array', 'min:1'],
            ],
            [],
            [
                'transaction.revision_reason' => '修正理由',
                'transaction.date' => '取引日',
                'transaction.description' => '摘要',
                'transaction.counterparty_id' => '取引先',
                'transaction.counterparty_name' => '取引先名',
                'journal_entries' => '仕訳明細',
            ]
        )->validate();
    }

    protected function validateSinglePairRevisionPayload(array $data): array
    {
        $validator = Validator::make(
            $data,
            [
                'revision_reason' => ['required', 'string', 'max:255'],
                'date' => ['sometimes', 'nullable', 'date'],
                'description' => ['sometimes', 'nullable', 'string', 'max:255'],
                'counterparty_id' => ['sometimes', 'nullable', 'integer', 'exists:counterparties,id'],
                'counterparty_name' => ['sometimes', 'nullable', 'string', 'max:255'],
                'debit_sub_account_id' => ['sometimes', 'integer', 'exists:sub_accounts,id'],
                'credit_sub_account_id' => ['sometimes', 'integer', 'exists:sub_accounts,id'],
                'tax_type' => ['sometimes', 'nullable', 'in:'.implode(',', JournalEntry::TAX_TYPES)],
                'gross_amount' => ['sometimes', 'integer', 'min:1'],
                'net_amount' => ['sometimes', 'integer', 'min:1'],
                'tax_amount' => ['sometimes', 'integer', 'min:0'],
            ],
            [],
            [
                'revision_reason' => '修正理由',
                'date' => '取引日',
                'description' => '摘要',
                'counterparty_id' => '取引先',
                'counterparty_name' => '取引先名',
                'debit_sub_account_id' => '借方補助科目',
                'credit_sub_account_id' => '貸方補助科目',
                'tax_type' => '消費税区分',
                'gross_amount' => '税込金額',
                'net_amount' => '税抜金額',
                'tax_amount' => '消費税額',
            ]
        );

        $validator->after(function ($validator) use ($data): void {
            $hasGrossAmount = array_key_exists('gross_amount', $data);
            $hasNetAmount = array_key_exists('net_amount', $data);
            $hasTaxAmount = array_key_exists('tax_amount', $data);

            if ($hasGrossAmount && ($hasNetAmount || $hasTaxAmount)) {
                $validator->errors()->add('gross_amount', '税込金額指定と税抜金額/消費税額指定は同時に指定できません。');
            }

            if (! $hasGrossAmount && ! $hasNetAmount && ! $hasTaxAmount) {
                $validator->errors()->add('gross_amount', '税込金額または税抜金額・消費税額を指定してください。');
            }

            if (! $hasGrossAmount && ($hasNetAmount xor $hasTaxAmount)) {
                $validator->errors()->add('net_amount', '税抜金額と消費税額はセットで指定してください。');
            }

            if (array_key_exists('counterparty_id', $data) && array_key_exists('counterparty_name', $data)) {
                $validator->errors()->add('counterparty_name', '取引先IDと取引先名は同時に指定できません。');
            }
        });

        return $validator->validate();
    }

    protected function lockTransactionForRevision(Transaction $transaction): Transaction
    {
        return Transaction::query()
            ->with('fiscalYear')
            ->lockForUpdate()
            ->findOrFail($transaction->getKey());
    }

    protected function reviseLockedTransaction(
        Transaction $lockedTransaction,
        User $user,
        array $transactionOverrides,
        array $journalEntries,
        bool $bypassServiceLock = false,
    ): Transaction {
        $this->ensureTransactionCanBeRevised($lockedTransaction, $bypassServiceLock);

        if ($lockedTransaction->revision()->exists()) {
            throw new \InvalidArgumentException('この取引はすでに修正されています。');
        }

        return AuditContext::within(AuditEvent::TransactionRevised, function () use (
            $lockedTransaction,
            $user,
            $transactionOverrides,
            $journalEntries,
        ): Transaction {
            $revisedTransaction = $this->transactionRegistrar->register(
                $lockedTransaction->fiscalYear,
                $this->buildRevisedTransactionData($lockedTransaction, $user, $transactionOverrides),
                $journalEntries,
                $user,
            );

            $lockedTransaction->forceFill([
                'is_active' => false,
                'deactivated_at' => now(),
                'deactivated_by' => $user->id,
                'deactivation_reason' => '修正による改訂',
            ])->save();

            $revisedTransaction = $revisedTransaction->fresh(['journalEntries', 'revisedFrom']);

            app(AuditLogger::class)->record(
                event: AuditEvent::TransactionRevised,
                targets: [
                    new AuditTarget(AuditTargetRole::Subject, $revisedTransaction),
                    new AuditTarget(AuditTargetRole::Source, $lockedTransaction),
                ],
                actor: $user,
                changes: AuditChanges::forTransactionRevised($revisedTransaction),
                reason: $transactionOverrides['revision_reason'] ?? null,
            );

            return $revisedTransaction;
        });
    }

    /**
     * @param  array<string, mixed>  $transactionOverrides
     * @return array<string, mixed>
     */
    protected function buildRevisedTransactionData(
        Transaction $transaction,
        User $user,
        array $transactionOverrides,
    ): array {
        $revisedTransactionData = [
            'date' => $transaction->date?->toDateString(),
            'description' => $transaction->description,
            'remarks' => $transaction->remarks,
            'is_opening_entry' => $transaction->is_opening_entry,
            'opening_entry_type' => $transaction->opening_entry_type,
            'counterparty_id' => $transaction->counterparty_id,
            'created_by' => $user->id,
            'revised_from_transaction_id' => $transaction->id,
            'revision_reason' => $transactionOverrides['revision_reason'],
        ];

        if (array_key_exists('date', $transactionOverrides)) {
            $revisedTransactionData['date'] = $transactionOverrides['date'];
        }

        if (array_key_exists('description', $transactionOverrides)) {
            $revisedTransactionData['description'] = $transactionOverrides['description'];
        }

        if (array_key_exists('counterparty_id', $transactionOverrides)) {
            $revisedTransactionData['counterparty_id'] = $transactionOverrides['counterparty_id'];
        }

        if (array_key_exists('counterparty_name', $transactionOverrides)) {
            unset($revisedTransactionData['counterparty_id']);
            $revisedTransactionData['counterparty_name'] = $transactionOverrides['counterparty_name'];
        }

        return $revisedTransactionData;
    }

    /**
     * @return array{0: JournalEntry, 1: JournalEntry}
     */
    protected function resolveSinglePairEntries(Transaction $transaction): array
    {
        $transaction->loadMissing('journalEntries');

        $debitEntries = $transaction->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->values();
        $creditEntries = $transaction->journalEntries
            ->where('type', JournalEntry::TYPE_CREDIT)
            ->values();

        if ($transaction->journalEntries->count() !== 2 || $debitEntries->count() !== 1 || $creditEntries->count() !== 1) {
            throw new \DomainException('single pair 改訂は借方1行・貸方1行の取引でのみ利用できます。');
        }

        /** @var JournalEntry $debitEntry */
        $debitEntry = $debitEntries->first();
        /** @var JournalEntry $creditEntry */
        $creditEntry = $creditEntries->first();

        return [$debitEntry, $creditEntry];
    }

    /**
     * @param  array<string, mixed>  $validated
     * @return array<int, array<string, int|string>>
     */
    protected function buildSinglePairJournalEntries(
        JournalEntry $debitEntry,
        JournalEntry $creditEntry,
        array $validated,
    ): array {
        $debitSubAccountId = (int) ($validated['debit_sub_account_id'] ?? $debitEntry->sub_account_id);
        $creditSubAccountId = (int) ($validated['credit_sub_account_id'] ?? $creditEntry->sub_account_id);

        $providedTaxType = $validated['tax_type'] ?? null;
        $taxOnCredit = $this->shouldPlaceTaxTypeOnCredit($providedTaxType, $debitEntry, $creditEntry);

        if ($taxOnCredit) {
            $creditTaxType = $providedTaxType ?? $creditEntry->tax_type;
            $debitTaxType = JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
        } else {
            $debitTaxType = $providedTaxType ?? $debitEntry->tax_type;
            $creditTaxType = JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
        }

        if (array_key_exists('gross_amount', $validated)) {
            $debitRevisionEntry = [
                'sub_account_id' => $debitSubAccountId,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => (int) $validated['gross_amount'],
                'tax_type' => $debitTaxType ?? JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ];

            if ($debitEntry->business_ratio !== null) {
                $debitRevisionEntry['business_ratio'] = (int) $debitEntry->business_ratio;
            }

            return [
                $debitRevisionEntry,
                [
                    'sub_account_id' => $creditSubAccountId,
                    'type' => JournalEntry::TYPE_CREDIT,
                    'gross_amount' => (int) $validated['gross_amount'],
                    'tax_type' => $creditTaxType ?? JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                ],
            ];
        }

        $netAmount = (int) $validated['net_amount'];
        $taxAmount = (int) $validated['tax_amount'];

        if ($taxOnCredit) {
            return [
                [
                    'sub_account_id' => $debitSubAccountId,
                    'type' => JournalEntry::TYPE_DEBIT,
                    'net_amount' => $netAmount + $taxAmount,
                    'tax_amount' => 0,
                    'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                ],
                [
                    'sub_account_id' => $creditSubAccountId,
                    'type' => JournalEntry::TYPE_CREDIT,
                    'net_amount' => $netAmount,
                    'tax_amount' => $taxAmount,
                    'tax_type' => $creditTaxType,
                ],
            ];
        }

        return [
            [
                'sub_account_id' => $debitSubAccountId,
                'type' => JournalEntry::TYPE_DEBIT,
                'net_amount' => $netAmount,
                'tax_amount' => $taxAmount,
                'tax_type' => $debitTaxType,
            ],
            [
                'sub_account_id' => $creditSubAccountId,
                'type' => JournalEntry::TYPE_CREDIT,
                'net_amount' => $netAmount + $taxAmount,
                'tax_amount' => 0,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ];
    }

    protected function shouldPlaceTaxTypeOnCredit(
        ?string $taxType,
        JournalEntry $debitEntry,
        JournalEntry $creditEntry,
    ): bool {
        $salesTaxTypes = [
            JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
            JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
        ];

        $purchaseTaxTypes = [
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
            JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
        ];

        if (in_array($taxType, $salesTaxTypes, true)) {
            return true;
        }

        if (in_array($taxType, $purchaseTaxTypes, true)) {
            return false;
        }

        // 中立的な区分 (exempt/out_of_scope/zero_rated/null) は元取引の税区分配置を踏襲する。
        $creditHadTax = $creditEntry->tax_type !== null
            && $creditEntry->tax_type !== JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
        $debitHadTax = $debitEntry->tax_type !== null
            && $debitEntry->tax_type !== JournalEntry::TAX_TYPE_OUT_OF_SCOPE;

        return $creditHadTax && ! $debitHadTax;
    }
}
