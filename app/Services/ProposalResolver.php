<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Account;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Support\TaxCategory;
use Illuminate\Support\Facades\DB;

class ProposalResolver
{
    use AuthorizesBusinessUnitAccess;

    private const CREDIT_CARD_LIABILITY_ACCOUNT = '未払金';

    private const BANK_ACCOUNT_ALIASES = [
        '普通預金',
        '預金',
        '当座預金',
        '銀行預金',
    ];

    /**
     * JSON 受信直後の初回解決。Layer 2 の fiscal_year_id / resolved_tax_type をまとめて更新する。
     * 日付修正時の再解決は resolveFiscalYearOnly() を使い、tax_type には触れない。
     */
    public function resolve(TransactionProposal $proposal, ?User $actor): TransactionProposal
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $proposal->loadMissing('proposalBatch.businessUnit.fiscalYears', 'journalProposals');

        DB::transaction(function () use ($proposal): void {
            $businessUnit = $proposal->proposalBatch->businessUnit;
            $fiscalYear = $this->findFiscalYear($businessUnit, $proposal->date?->toDateString());

            $proposal->forceFill([
                'fiscal_year_id' => $fiscalYear?->id,
                'resolved_counterparty_id' => $this->resolveCounterpartyId($businessUnit, $proposal),
            ])->save();

            foreach ($proposal->journalProposals as $journalProposal) {
                $journalProposal->forceFill([
                    'resolved_sub_account_id' => $this->resolveSubAccountId($businessUnit, $journalProposal),
                    'resolved_tax_type' => $this->resolveTaxType($businessUnit, $fiscalYear, $journalProposal),
                ])->save();
            }
        });

        return $proposal->load('fiscalYear', 'journalProposals');
    }

    public function resolveFiscalYearOnly(TransactionProposal $proposal, ?User $actor): TransactionProposal
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $proposal->loadMissing('proposalBatch.businessUnit.fiscalYears');

        $proposal->forceFill([
            'fiscal_year_id' => $this->findFiscalYear(
                $proposal->proposalBatch->businessUnit,
                $proposal->date?->toDateString(),
            )?->id,
        ])->save();

        return $proposal->load('fiscalYear');
    }

    private function findFiscalYear(BusinessUnit $businessUnit, ?string $date): ?FiscalYear
    {
        if ($date === null) {
            return null;
        }

        return FiscalYear::findForDate($businessUnit, $date);
    }

    private function resolveCounterpartyId(BusinessUnit $businessUnit, TransactionProposal $proposal): ?int
    {
        $snapshot = is_array($proposal->counterparty_snapshot) ? $proposal->counterparty_snapshot : null;

        if ($snapshot === null) {
            return null;
        }

        $name = $this->normalizeCounterpartyName($snapshot['name'] ?? null);
        $rawInvoiceNumber = is_string($snapshot['invoice_number'] ?? null) ? $snapshot['invoice_number'] : null;
        $registrationNumber = Counterparty::normalizeRegistrationNumber($rawInvoiceNumber);

        if ($this->invoiceNumberIsProvided($rawInvoiceNumber) && $registrationNumber === null) {
            return null;
        }

        if ($registrationNumber !== null) {
            return $this->resolveCounterpartyIdByRegistrationNumber($businessUnit, $registrationNumber, $name);
        }

        if ($name === null) {
            return null;
        }

        $matches = $businessUnit->counterparties()
            ->where('name', $name)
            ->get();

        if ($matches->count() !== 1) {
            return null;
        }

        $counterparty = $matches->sole();

        return $counterparty->registration_number === null
            ? $counterparty->id
            : null;
    }

    private function resolveCounterpartyIdByRegistrationNumber(
        BusinessUnit $businessUnit,
        string $registrationNumber,
        ?string $name,
    ): ?int {
        $matches = $businessUnit->counterparties()
            ->where('registration_number', $registrationNumber)
            ->get();

        if ($matches->count() !== 1) {
            return null;
        }

        $counterparty = $matches->sole();

        if ($name !== null && $counterparty->name !== $name) {
            return null;
        }

        return $counterparty->id;
    }

    private function normalizeCounterpartyName(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $name = trim((string) $value);

        return $name === '' ? null : $name;
    }

    private function invoiceNumberIsProvided(?string $value): bool
    {
        if ($value === null) {
            return false;
        }

        return trim($value) !== '';
    }

    private function resolveSubAccountId(BusinessUnit $businessUnit, JournalProposal $journalProposal): ?int
    {
        $accountName = $journalProposal->account_name;

        if ($accountName === null) {
            return null;
        }

        $subAccountName = $journalProposal->sub_account_name;

        if (in_array($accountName, self::BANK_ACCOUNT_ALIASES, true)) {
            $resolvedBankSubAccountId = $this->resolveBankAccountSubAccountId($businessUnit, $subAccountName);

            if ($resolvedBankSubAccountId !== null) {
                return $resolvedBankSubAccountId;
            }
        }

        if ($accountName === self::CREDIT_CARD_LIABILITY_ACCOUNT) {
            $resolvedCreditCardSubAccountId = $this->resolveCreditCardLiabilitySubAccountId($businessUnit, $subAccountName);

            if ($resolvedCreditCardSubAccountId !== null) {
                return $resolvedCreditCardSubAccountId;
            }
        }

        $account = $businessUnit->getAccountByName($accountName);

        if (! $account instanceof Account) {
            return null;
        }

        $resolvedSubAccount = $businessUnit->getSubAccountByName(
            $accountName,
            $subAccountName ?? $accountName,
        );

        return $resolvedSubAccount?->id;
    }

    private function resolveBankAccountSubAccountId(BusinessUnit $businessUnit, ?string $subAccountName): ?int
    {
        $name = $this->normalizeSubAccountName($subAccountName);

        if ($name === null) {
            return null;
        }

        $bankAccounts = $businessUnit->bankAccounts()
            ->where(function ($query) use ($name): void {
                $query->where('display_name', $name)
                    ->orWhereRelation('subAccount', 'name', $name);
            })
            ->get();

        if ($bankAccounts->count() !== 1) {
            return null;
        }

        return $bankAccounts->sole()->sub_account_id;
    }

    private function resolveCreditCardLiabilitySubAccountId(BusinessUnit $businessUnit, ?string $subAccountName): ?int
    {
        $name = $this->normalizeSubAccountName($subAccountName);

        if ($name === null) {
            return null;
        }

        $creditCards = $businessUnit->creditCards()
            ->where('name', $name)
            ->whereNotNull('liability_sub_account_id')
            ->get();

        if ($creditCards->count() !== 1) {
            return null;
        }

        return $creditCards->sole()->liability_sub_account_id;
    }

    private function normalizeSubAccountName(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $name = trim($value);

        return $name === '' ? null : $name;
    }

    private function resolveTaxType(
        BusinessUnit $businessUnit,
        ?FiscalYear $fiscalYear,
        JournalProposal $journalProposal,
    ): ?string {
        $taxCategory = $journalProposal->tax_category;

        if ($taxCategory === null) {
            return JournalEntry::TAX_TYPE_OUT_OF_SCOPE;
        }

        return match ($taxCategory) {
            TaxCategory::EXEMPT => JournalEntry::TAX_TYPE_EXEMPT,
            TaxCategory::OUT_OF_SCOPE => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            TaxCategory::ZERO_RATED => JournalEntry::TAX_TYPE_ZERO_RATED,
            TaxCategory::TAXABLE_10,
            TaxCategory::REDUCED_8 => $this->resolveTaxableTaxType($businessUnit, $fiscalYear, $journalProposal, $taxCategory),
            default => null,
        };
    }

    private function resolveTaxableTaxType(
        BusinessUnit $businessUnit,
        ?FiscalYear $fiscalYear,
        JournalProposal $journalProposal,
        string $taxCategory,
    ): ?string {
        if ($fiscalYear === null) {
            return null;
        }

        $accountName = $journalProposal->account_name;

        if ($accountName === null) {
            return null;
        }

        $account = $businessUnit->getAccountByName($accountName);

        if (! $account instanceof Account) {
            return null;
        }

        if (! $fiscalYear->is_taxable) {
            return JournalEntry::deemedTaxTypeForSide($journalProposal->side);
        }

        if ($journalProposal->side === JournalProposal::SIDE_CREDIT && $account->type === Account::TYPE_REVENUE) {
            return $taxCategory === TaxCategory::REDUCED_8
                ? JournalEntry::TAX_TYPE_TAXABLE_SALES_8
                : JournalEntry::TAX_TYPE_TAXABLE_SALES_10;
        }

        if (
            $journalProposal->side === JournalProposal::SIDE_DEBIT
            && in_array($account->type, [Account::TYPE_EXPENSE, Account::TYPE_ASSET], true)
        ) {
            return $taxCategory === TaxCategory::REDUCED_8
                ? JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8
                : JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10;
        }

        return null;
    }
}
