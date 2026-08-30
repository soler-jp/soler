<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Counterparty;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ProposalConfirmer
{
    use AuthorizesBusinessUnitAccess;

    private const TERMINAL_STATUSES = [
        TransactionProposal::STATUS_APPROVED,
        TransactionProposal::STATUS_REJECTED,
        TransactionProposal::STATUS_DUPLICATE,
        TransactionProposal::STATUS_IGNORED,
    ];

    private const WITHHOLDING_ACCOUNT_NAME = '事業主貸';

    private const WITHHOLDING_SUB_ACCOUNT_NAME = '源泉徴収';

    public function __construct(
        private readonly TransactionRegistrar $transactionRegistrar,
    ) {}

    public function confirm(TransactionProposal $proposal, ?User $actor): TransactionProposal
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        return DB::transaction(function () use ($proposal, $actor): TransactionProposal {
            $lockedProposal = TransactionProposal::query()
                ->with([
                    'proposalBatch.businessUnit.fiscalYears',
                    'journalProposals',
                    'transaction',
                    'resolvedCounterparty',
                    'overriddenCounterparty',
                ])
                ->lockForUpdate()
                ->findOrFail($proposal->getKey());

            $this->authorizeBusinessUnitAccess($lockedProposal, $actor, __('proposals.validation.business_unit_forbidden'));

            if ($lockedProposal->status !== TransactionProposal::STATUS_UNREVIEWED) {
                return $lockedProposal->fresh($this->proposalRelations());
            }

            $this->ensureProposalHasBothSides($lockedProposal);

            $fiscalYear = $this->resolveFiscalYearForConfirmation($lockedProposal);
            $journalEntriesData = $this->buildJournalEntriesData($lockedProposal);
            $counterparty = $this->resolveCounterpartyForConfirmation($lockedProposal, $actor, $fiscalYear);

            $transaction = $this->transactionRegistrar->register(
                $fiscalYear,
                $this->buildTransactionData($lockedProposal, $counterparty, $actor),
                $journalEntriesData,
                $actor,
            );

            $lockedProposal->forceFill([
                'fiscal_year_id' => $fiscalYear->id,
                'transaction_id' => $transaction->id,
                'status' => TransactionProposal::STATUS_APPROVED,
                'reviewed_by' => $actor?->id,
                'reviewed_at' => now(),
            ])->save();

            $this->updateBatchStatus($lockedProposal->proposalBatch);

            return $lockedProposal->fresh($this->proposalRelations());
        }, attempts: 5);
    }

    public function reject(TransactionProposal $proposal, ?User $actor): TransactionProposal
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        return DB::transaction(function () use ($proposal, $actor): TransactionProposal {
            $lockedProposal = TransactionProposal::query()
                ->with('proposalBatch')
                ->lockForUpdate()
                ->findOrFail($proposal->getKey());

            $this->authorizeBusinessUnitAccess($lockedProposal, $actor, __('proposals.validation.business_unit_forbidden'));

            if ($lockedProposal->status !== TransactionProposal::STATUS_UNREVIEWED) {
                return $lockedProposal->fresh($this->proposalRelations());
            }

            $lockedProposal->forceFill([
                'status' => TransactionProposal::STATUS_REJECTED,
                'reviewed_by' => $actor?->id,
                'reviewed_at' => now(),
            ])->save();

            $this->updateBatchStatus($lockedProposal->proposalBatch);

            return $lockedProposal->fresh($this->proposalRelations());
        }, attempts: 5);
    }

    private function ensureProposalHasBothSides(TransactionProposal $proposal): void
    {
        $sides = $proposal->journalProposals
            ->map(fn (JournalProposal $journalProposal): ?string => $this->finalSide($journalProposal))
            ->filter()
            ->unique()
            ->values();

        if (
            ! $sides->contains(JournalProposal::SIDE_DEBIT)
            || ! $sides->contains(JournalProposal::SIDE_CREDIT)
        ) {
            throw ValidationException::withMessages([
                'journal_proposals' => [__('proposals.validation.incomplete_journal_sides')],
            ]);
        }
    }

    private function resolveFiscalYearForConfirmation(TransactionProposal $proposal): FiscalYear
    {
        $businessUnit = $proposal->proposalBatch->businessUnit;
        $date = $this->finalDate($proposal);

        $fiscalYear = $date === null
            ? null
            : FiscalYear::findForDate($businessUnit, $date);

        if ($fiscalYear === null) {
            throw ValidationException::withMessages([
                'date' => [__('proposals.validation.unresolved_fiscal_year')],
            ]);
        }

        return $fiscalYear;
    }

    /**
     * @return list<array<string, int|string|null>>
     */
    private function buildJournalEntriesData(TransactionProposal $proposal): array
    {
        $journalEntriesData = [];
        $withholdingSubAccountId = $proposal->proposalBatch->businessUnit
            ->getSubAccountByName(self::WITHHOLDING_ACCOUNT_NAME, self::WITHHOLDING_SUB_ACCOUNT_NAME)
            ?->id;

        foreach ($proposal->journalProposals->sortBy('line_order') as $journalProposal) {
            $subAccountId = $this->finalSubAccountId($journalProposal);
            $taxType = $this->finalTaxType($journalProposal);
            $amount = $this->finalAmount($journalProposal);

            if ($this->isWithholdingJournalProposal($journalProposal)) {
                $subAccountId = $withholdingSubAccountId ?? $subAccountId;
                $taxType = JournalEntry::TAX_TYPE_OUT_OF_SCOPE;

                if ($amount <= 0) {
                    continue;
                }
            }

            if ($subAccountId === null) {
                throw ValidationException::withMessages([
                    'journal_proposals' => [__('proposals.validation.unresolved_sub_account')],
                ]);
            }

            if ($taxType === null) {
                throw ValidationException::withMessages([
                    'journal_proposals' => [__('proposals.validation.unresolved_tax_type')],
                ]);
            }

            $journalEntriesData[] = [
                'sub_account_id' => $subAccountId,
                'type' => $this->finalSide($journalProposal),
                'gross_amount' => $amount,
                'tax_type' => $taxType,
            ];
        }

        return $journalEntriesData;
    }

    private function resolveCounterpartyForConfirmation(
        TransactionProposal $proposal,
        ?User $actor,
        FiscalYear $fiscalYear,
    ): ?Counterparty {
        if ((bool) $proposal->counterparty_id_is_overridden) {
            return $proposal->overridden_counterparty_id === null
                ? null
                : $this->findCounterpartyWithinBusinessUnit($proposal, $proposal->overridden_counterparty_id);
        }

        if ($this->hasCounterpartyFieldOverrides($proposal)) {
            return $this->createCounterpartyFromValues(
                $proposal,
                $actor,
                $fiscalYear,
                $this->finalCounterpartyName($proposal),
                $this->finalCounterpartyFormalName($proposal),
                $this->finalCounterpartyInvoiceNumber($proposal),
                $this->finalCounterpartyInvoiceStatus($proposal),
            );
        }

        if ($proposal->resolved_counterparty_id !== null) {
            return $this->findCounterpartyWithinBusinessUnit($proposal, $proposal->resolved_counterparty_id);
        }

        $snapshot = is_array($proposal->counterparty_snapshot) ? $proposal->counterparty_snapshot : null;

        if ($snapshot === null) {
            return null;
        }

        return $this->createCounterpartyFromValues(
            $proposal,
            $actor,
            $fiscalYear,
            $this->normalizeOptionalString($snapshot['name'] ?? null),
            $this->normalizeOptionalString($snapshot['formal_name'] ?? null),
            $this->normalizeOptionalString($snapshot['invoice_number'] ?? null),
            $this->normalizeOptionalString($snapshot['invoice_status'] ?? null),
        );
    }

    private function createCounterpartyFromValues(
        TransactionProposal $proposal,
        ?User $actor,
        FiscalYear $fiscalYear,
        ?string $name,
        ?string $formalName,
        ?string $invoiceNumber,
        ?string $invoiceStatus,
    ): Counterparty {
        if ($name === null) {
            throw ValidationException::withMessages([
                'counterparty.name' => [__('proposals.validation.counterparty_name_required')],
            ]);
        }

        $registrationNumber = null;

        if ($invoiceNumber !== null) {
            $registrationNumber = Counterparty::normalizeRegistrationNumber($invoiceNumber);

            if ($registrationNumber === null) {
                throw ValidationException::withMessages([
                    'counterparty.invoice_number' => [__('proposals.validation.invalid_counterparty_invoice_number')],
                ]);
            }
        }

        $businessUnit = $proposal->proposalBatch->businessUnit;
        $counterparty = $businessUnit->createCounterparty([
            'name' => $name,
            'formal_name' => $formalName,
            'registration_number' => $registrationNumber,
        ], $actor);

        $qualificationStatus = $this->mapInvoiceStatusToQualificationStatus($invoiceStatus);

        if ($qualificationStatus !== null) {
            $counterparty->setQualificationStatus(
                $qualificationStatus,
                $actor,
                $fiscalYear->start_date instanceof Carbon ? $fiscalYear->start_date : null,
            );
        }

        return $counterparty->refresh();
    }

    private function mapInvoiceStatusToQualificationStatus(?string $invoiceStatus): ?string
    {
        return match ($invoiceStatus) {
            'registered' => Counterparty::QUALIFICATION_STATUS_QUALIFIED,
            'not_registered' => Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED,
            default => null,
        };
    }

    /**
     * @return array<string, mixed>
     */
    private function buildTransactionData(
        TransactionProposal $proposal,
        ?Counterparty $counterparty,
        ?User $actor,
    ): array {
        return [
            'date' => $this->finalDate($proposal),
            'description' => $this->finalDescription($proposal),
            'counterparty_id' => $counterparty?->id,
            'created_by' => $actor?->id,
        ];
    }

    private function updateBatchStatus(ProposalBatch $batch): void
    {
        $remainingCount = $batch->transactionProposals()
            ->whereNotIn('status', self::TERMINAL_STATUSES)
            ->count();

        $batch->forceFill([
            'status' => $remainingCount === 0
                ? ProposalBatch::STATUS_COMPLETED
                : ProposalBatch::STATUS_REVIEWING,
        ])->save();
    }

    /**
     * @return list<string>
     */
    private function proposalRelations(): array
    {
        return [
            'proposalBatch',
            'fiscalYear',
            'transaction.journalEntries',
            'journalProposals',
            'reviewer',
            'resolvedCounterparty',
            'overriddenCounterparty',
        ];
    }

    private function findCounterpartyWithinBusinessUnit(TransactionProposal $proposal, int $counterpartyId): Counterparty
    {
        $counterparty = $proposal->proposalBatch->businessUnit->counterparties()
            ->whereKey($counterpartyId)
            ->first();

        if ($counterparty instanceof Counterparty) {
            return $counterparty;
        }

        throw ValidationException::withMessages([
            'counterparty_id' => [__('proposals.validation.invalid_counterparty_override')],
        ]);
    }

    private function hasCounterpartyFieldOverrides(TransactionProposal $proposal): bool
    {
        return (bool) $proposal->counterparty_name_is_overridden
            || (bool) $proposal->counterparty_formal_name_is_overridden
            || (bool) $proposal->counterparty_invoice_number_is_overridden
            || (bool) $proposal->counterparty_invoice_status_is_overridden;
    }

    private function finalDate(TransactionProposal $proposal): ?string
    {
        $date = $proposal->date_is_overridden
            ? $proposal->overridden_date
            : $proposal->date;

        return $date?->toDateString();
    }

    private function finalDescription(TransactionProposal $proposal): ?string
    {
        return (bool) $proposal->description_is_overridden
            ? $proposal->overridden_description
            : $proposal->description;
    }

    private function finalCounterpartyName(TransactionProposal $proposal): ?string
    {
        if ((bool) $proposal->counterparty_name_is_overridden) {
            return $proposal->overridden_counterparty_name;
        }

        $snapshot = is_array($proposal->counterparty_snapshot) ? $proposal->counterparty_snapshot : [];

        return $this->normalizeOptionalString($snapshot['name'] ?? null);
    }

    private function finalCounterpartyFormalName(TransactionProposal $proposal): ?string
    {
        if ((bool) $proposal->counterparty_formal_name_is_overridden) {
            return $proposal->overridden_counterparty_formal_name;
        }

        $snapshot = is_array($proposal->counterparty_snapshot) ? $proposal->counterparty_snapshot : [];

        return $this->normalizeOptionalString($snapshot['formal_name'] ?? null);
    }

    private function finalCounterpartyInvoiceNumber(TransactionProposal $proposal): ?string
    {
        if ((bool) $proposal->counterparty_invoice_number_is_overridden) {
            return $proposal->overridden_counterparty_invoice_number;
        }

        $snapshot = is_array($proposal->counterparty_snapshot) ? $proposal->counterparty_snapshot : [];

        return $this->normalizeOptionalString($snapshot['invoice_number'] ?? null);
    }

    private function finalCounterpartyInvoiceStatus(TransactionProposal $proposal): ?string
    {
        if ((bool) $proposal->counterparty_invoice_status_is_overridden) {
            return $proposal->overridden_counterparty_invoice_status;
        }

        $snapshot = is_array($proposal->counterparty_snapshot) ? $proposal->counterparty_snapshot : [];

        return $this->normalizeOptionalString($snapshot['invoice_status'] ?? null);
    }

    private function finalSide(JournalProposal $journalProposal): ?string
    {
        return (bool) $journalProposal->side_is_overridden
            ? $journalProposal->overridden_side
            : $journalProposal->side;
    }

    private function finalSubAccountId(JournalProposal $journalProposal): ?int
    {
        return (bool) $journalProposal->sub_account_id_is_overridden
            ? $journalProposal->overridden_sub_account_id
            : $journalProposal->resolved_sub_account_id;
    }

    private function finalTaxType(JournalProposal $journalProposal): ?string
    {
        return (bool) $journalProposal->tax_type_is_overridden
            ? $journalProposal->overridden_tax_type
            : $journalProposal->resolved_tax_type;
    }

    private function finalAmount(JournalProposal $journalProposal): int
    {
        return (int) ((bool) $journalProposal->amount_is_overridden
            ? $journalProposal->overridden_amount
            : $journalProposal->amount);
    }

    private function isWithholdingJournalProposal(JournalProposal $journalProposal): bool
    {
        return $journalProposal->side === JournalProposal::SIDE_DEBIT
            && ($journalProposal->sub_account_name === self::WITHHOLDING_SUB_ACCOUNT_NAME
                || $journalProposal->account_name === self::WITHHOLDING_ACCOUNT_NAME);
    }

    private function normalizeOptionalString(mixed $value): ?string
    {
        if ($value === null) {
            return null;
        }

        $normalized = trim((string) $value);

        return $normalized === '' ? null : $normalized;
    }
}
