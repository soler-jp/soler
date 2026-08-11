<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BankAccount;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use DomainException;

class OpeningBalanceUpdater
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        protected TransactionRevisor $transactionRevisor,
    ) {}

    /**
     * @param  array<int, array{bank_account: BankAccount, opening_balance: int}>  $bankAccounts
     */
    public function update(FiscalYear $fiscalYear, array $bankAccounts, ?User $actor): void
    {
        $this->authorizeBusinessUnitAccess($fiscalYear, $actor, 'この会計年度に銀行口座を登録する権限がありません。');
        assert($actor instanceof User);

        if ($bankAccounts === []) {
            throw new DomainException('銀行口座を1件以上入力してください。');
        }

        $businessUnit = $fiscalYear->resolveBusinessUnit();

        foreach ($bankAccounts as $bankAccountEntry) {
            if (! $bankAccountEntry['bank_account']->resolveBusinessUnit()->is($businessUnit)) {
                throw new DomainException('指定された銀行口座は対象の事業体に属していません。');
            }
        }

        $openingEntry = $this->activeOpeningEntry($fiscalYear);
        $bankAccountsWithBalance = array_values(array_filter(
            $bankAccounts,
            fn (array $bankAccountEntry): bool => $bankAccountEntry['opening_balance'] > 0,
        ));

        if ($openingEntry === null) {
            if ($bankAccountsWithBalance === []) {
                return;
            }

            $fiscalYear->registerOpeningEntry(array_map(
                fn (array $bankAccountEntry): array => [
                    'account_name' => 'その他の預金',
                    'sub_account_name' => $bankAccountEntry['bank_account']->subAccount->name,
                    'amount' => $bankAccountEntry['opening_balance'],
                ],
                $bankAccountsWithBalance,
            ), $actor);

            return;
        }

        if ($bankAccountsWithBalance === []) {
            return;
        }

        $creditEntry = $openingEntry->journalEntries
            ->firstWhere('type', JournalEntry::TYPE_CREDIT);

        if ($creditEntry === null) {
            throw new DomainException('既存の期首仕訳に貸方行が存在しません。');
        }

        if ($openingEntry->journalEntries->where('type', JournalEntry::TYPE_CREDIT)->count() > 1) {
            throw new DomainException('既存の期首仕訳に貸方行が複数存在するため、銀行口座の登録を続行できません。');
        }

        $revisedJournalEntries = $openingEntry->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->map(fn (JournalEntry $entry): array => [
                'sub_account_id' => $entry->sub_account_id,
                'type' => JournalEntry::TYPE_DEBIT,
                'net_amount' => $entry->net_amount,
            ]);

        foreach ($bankAccountsWithBalance as $bankAccountEntry) {
            $revisedJournalEntries->push([
                'sub_account_id' => $bankAccountEntry['bank_account']->sub_account_id,
                'type' => JournalEntry::TYPE_DEBIT,
                'net_amount' => $bankAccountEntry['opening_balance'],
            ]);
        }

        $revisedJournalEntries = $revisedJournalEntries->values();
        $totalDebit = $revisedJournalEntries->sum('net_amount');

        $revisedJournalEntries->push([
            'sub_account_id' => $creditEntry->sub_account_id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => $totalDebit,
        ]);

        $this->transactionRevisor->revise($openingEntry, $actor, [
            'transaction' => [
                'revision_reason' => '銀行口座の期首残高を更新',
            ],
            'journal_entries' => $revisedJournalEntries->all(),
        ]);
    }

    protected function activeOpeningEntry(FiscalYear $fiscalYear): ?Transaction
    {
        return $fiscalYear->transactions()
            ->with('journalEntries')
            ->where('is_opening_entry', true)
            ->where('is_active', true)
            ->first();
    }
}
