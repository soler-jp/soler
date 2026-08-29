<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Account;
use App\Models\BusinessUnit;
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
            ])->save();

            foreach ($proposal->journalProposals as $journalProposal) {
                $journalProposal->forceFill([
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

        return $businessUnit->fiscalYears()
            ->whereDate('start_date', '<=', $date)
            ->whereDate('end_date', '>=', $date)
            ->first();
    }

    private function resolveTaxType(
        BusinessUnit $businessUnit,
        ?FiscalYear $fiscalYear,
        JournalProposal $journalProposal,
    ): ?string {
        $taxCategory = $journalProposal->tax_category;

        if ($taxCategory === null) {
            return null;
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
