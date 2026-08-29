<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\JournalProposal;
use App\Models\TransactionProposal;
use App\Models\User;
use Carbon\CarbonInterface;

class ProposalReviewService
{
    use AuthorizesBusinessUnitAccess;

    private const SOURCE_OVERRIDDEN = 'overridden';

    private const SOURCE_RESOLVED = 'resolved';

    private const SOURCE_RAW = 'raw';

    /**
     * @return array{
     *     id: int,
     *     line_order: int,
     *     date: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *     description: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *     counterparty: array{
     *         id: array{value: ?int, display_value: ?string, source: string, is_unresolved: bool},
     *         name: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *         formal_name: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *         invoice_number: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *         invoice_status: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *     },
     *     journal_proposals: list<array{
     *         id: int,
     *         line_order: int,
     *         side: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *         sub_account: array{value: ?int, display_value: ?string, source: string, is_unresolved: bool},
     *         tax_type: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *         amount: array{value: ?int, display_value: ?int, source: string, is_unresolved: bool},
     *     }>
     * }
     */
    public function build(TransactionProposal $proposal, ?User $actor): array
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $proposal->loadMissing([
            'resolvedCounterparty',
            'overriddenCounterparty',
            'journalProposals.resolvedSubAccount.bankAccount',
            'journalProposals.overriddenSubAccount.bankAccount',
        ]);

        $counterpartySnapshot = is_array($proposal->counterparty_snapshot)
            ? $proposal->counterparty_snapshot
            : [];

        return [
            'id' => (int) $proposal->id,
            'line_order' => (int) $proposal->line_order,
            'date' => $this->resolveRawField(
                (bool) $proposal->date_is_overridden,
                $this->dateToString($proposal->overridden_date),
                $this->dateToString($proposal->date),
            ),
            'description' => $this->resolveRawField(
                (bool) $proposal->description_is_overridden,
                $proposal->overridden_description,
                $proposal->description,
            ),
            'counterparty' => [
                'id' => $this->resolveCounterpartyIdField($proposal, $counterpartySnapshot),
                'name' => $this->resolveRawField(
                    (bool) $proposal->counterparty_name_is_overridden,
                    $proposal->overridden_counterparty_name,
                    $this->nullableString($counterpartySnapshot['name'] ?? null),
                ),
                'formal_name' => $this->resolveRawField(
                    (bool) $proposal->counterparty_formal_name_is_overridden,
                    $proposal->overridden_counterparty_formal_name,
                    $this->nullableString($counterpartySnapshot['formal_name'] ?? null),
                ),
                'invoice_number' => $this->resolveRawField(
                    (bool) $proposal->counterparty_invoice_number_is_overridden,
                    $proposal->overridden_counterparty_invoice_number,
                    $this->nullableString($counterpartySnapshot['invoice_number'] ?? null),
                ),
                'invoice_status' => $this->resolveRawField(
                    (bool) $proposal->counterparty_invoice_status_is_overridden,
                    $proposal->overridden_counterparty_invoice_status,
                    $this->nullableString($counterpartySnapshot['invoice_status'] ?? null),
                ),
            ],
            'journal_proposals' => $proposal->journalProposals
                ->sortBy('line_order')
                ->values()
                ->map(fn (JournalProposal $journalProposal): array => $this->buildJournalProposalView($journalProposal))
                ->all(),
        ];
    }

    /**
     * @return array{
     *     id: int,
     *     line_order: int,
     *     side: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *     sub_account: array{value: ?int, display_value: ?string, source: string, is_unresolved: bool},
     *     tax_type: array{value: ?string, display_value: ?string, source: string, is_unresolved: bool},
     *     amount: array{value: ?int, display_value: ?int, source: string, is_unresolved: bool},
     * }
     */
    private function buildJournalProposalView(JournalProposal $journalProposal): array
    {
        return [
            'id' => (int) $journalProposal->id,
            'line_order' => (int) $journalProposal->line_order,
            'side' => $this->resolveRawField(
                (bool) $journalProposal->side_is_overridden,
                $journalProposal->overridden_side,
                $journalProposal->side,
            ),
            'sub_account' => $this->resolveSubAccountField($journalProposal),
            'tax_type' => $this->resolveTaxTypeField($journalProposal),
            'amount' => $this->resolveRawField(
                (bool) $journalProposal->amount_is_overridden,
                $journalProposal->overridden_amount,
                $journalProposal->amount,
            ),
        ];
    }

    /**
     * @param  array<string, mixed>  $counterpartySnapshot
     * @return array{value: ?int, display_value: ?string, source: string, is_unresolved: bool}
     */
    private function resolveCounterpartyIdField(TransactionProposal $proposal, array $counterpartySnapshot): array
    {
        if ((bool) $proposal->counterparty_id_is_overridden) {
            return $this->state(
                source: self::SOURCE_OVERRIDDEN,
                value: $proposal->overridden_counterparty_id,
                displayValue: $proposal->overriddenCounterparty?->name,
                isUnresolved: false,
            );
        }

        if ($proposal->resolved_counterparty_id !== null) {
            return $this->state(
                source: self::SOURCE_RESOLVED,
                value: $proposal->resolved_counterparty_id,
                displayValue: $proposal->resolvedCounterparty?->name,
                isUnresolved: false,
            );
        }

        return $this->state(
            source: self::SOURCE_RAW,
            value: null,
            displayValue: $this->nullableString($counterpartySnapshot['name'] ?? null),
            isUnresolved: true,
        );
    }

    /**
     * @return array{value: ?int, display_value: ?string, source: string, is_unresolved: bool}
     */
    private function resolveSubAccountField(JournalProposal $journalProposal): array
    {
        if ((bool) $journalProposal->sub_account_id_is_overridden) {
            return $this->state(
                source: self::SOURCE_OVERRIDDEN,
                value: $journalProposal->overridden_sub_account_id,
                displayValue: $journalProposal->overriddenSubAccount?->displayName(),
                isUnresolved: false,
            );
        }

        if ($journalProposal->resolved_sub_account_id !== null) {
            return $this->state(
                source: self::SOURCE_RESOLVED,
                value: $journalProposal->resolved_sub_account_id,
                displayValue: $journalProposal->resolvedSubAccount?->displayName(),
                isUnresolved: false,
            );
        }

        return $this->state(
            source: self::SOURCE_RAW,
            value: null,
            displayValue: $this->nullableString($journalProposal->sub_account_name),
            isUnresolved: true,
        );
    }

    /**
     * @return array{value: ?string, display_value: ?string, source: string, is_unresolved: bool}
     */
    private function resolveTaxTypeField(JournalProposal $journalProposal): array
    {
        if ((bool) $journalProposal->tax_type_is_overridden) {
            return $this->state(
                source: self::SOURCE_OVERRIDDEN,
                value: $journalProposal->overridden_tax_type,
                displayValue: $this->taxTypeDisplayValue($journalProposal->overridden_tax_type),
                isUnresolved: false,
            );
        }

        if ($journalProposal->resolved_tax_type !== null) {
            return $this->state(
                source: self::SOURCE_RESOLVED,
                value: $journalProposal->resolved_tax_type,
                displayValue: $this->taxTypeDisplayValue($journalProposal->resolved_tax_type),
                isUnresolved: false,
            );
        }

        return $this->state(
            source: self::SOURCE_RAW,
            value: null,
            displayValue: $this->nullableString($journalProposal->tax_category),
            isUnresolved: true,
        );
    }

    /**
     * @return array{value: mixed, display_value: mixed, source: string, is_unresolved: bool}
     */
    private function resolveRawField(
        bool $isOverridden,
        mixed $overriddenValue,
        mixed $rawValue,
    ): array {
        if ($isOverridden) {
            return $this->state(
                source: self::SOURCE_OVERRIDDEN,
                value: $overriddenValue,
                displayValue: $overriddenValue,
                isUnresolved: false,
            );
        }

        return $this->state(
            source: self::SOURCE_RAW,
            value: $rawValue,
            displayValue: $rawValue,
            isUnresolved: false,
        );
    }

    /**
     * @return array{value: mixed, display_value: mixed, source: string, is_unresolved: bool}
     */
    private function state(string $source, mixed $value, mixed $displayValue, bool $isUnresolved): array
    {
        return [
            'value' => $value,
            'display_value' => $displayValue,
            'source' => $source,
            'is_unresolved' => $isUnresolved,
        ];
    }

    private function dateToString(mixed $value): ?string
    {
        if (! $value instanceof CarbonInterface) {
            return null;
        }

        return $value->toDateString();
    }

    private function taxTypeDisplayValue(?string $value): ?string
    {
        if ($value === null) {
            return null;
        }

        return __('transactions.journal_form.tax_type_labels.'.$value);
    }

    private function nullableString(mixed $value): ?string
    {
        if (! is_string($value)) {
            return null;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
