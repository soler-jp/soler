<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\JournalProposal;
use App\Models\SubAccount;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Support\InvoiceRegistrationStatus;
use App\Support\TaxCategory;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ProposalReviewService
{
    use AuthorizesBusinessUnitAccess;

    private const TRANSACTION_OVERRIDE_FIELDS = [
        'date' => ['value' => 'overridden_date', 'flag' => 'date_is_overridden'],
        'description' => ['value' => 'overridden_description', 'flag' => 'description_is_overridden'],
        'counterparty_id' => ['value' => 'overridden_counterparty_id', 'flag' => 'counterparty_id_is_overridden'],
        'counterparty_name' => ['value' => 'overridden_counterparty_name', 'flag' => 'counterparty_name_is_overridden'],
        'counterparty_formal_name' => ['value' => 'overridden_counterparty_formal_name', 'flag' => 'counterparty_formal_name_is_overridden'],
        'counterparty_invoice_number' => ['value' => 'overridden_counterparty_invoice_number', 'flag' => 'counterparty_invoice_number_is_overridden'],
        'counterparty_invoice_status' => ['value' => 'overridden_counterparty_invoice_status', 'flag' => 'counterparty_invoice_status_is_overridden'],
    ];

    private const JOURNAL_OVERRIDE_FIELDS = [
        'side' => ['value' => 'overridden_side', 'flag' => 'side_is_overridden'],
        'sub_account_id' => ['value' => 'overridden_sub_account_id', 'flag' => 'sub_account_id_is_overridden'],
        'tax_type' => ['value' => 'overridden_tax_type', 'flag' => 'tax_type_is_overridden'],
        'amount' => ['value' => 'overridden_amount', 'flag' => 'amount_is_overridden'],
    ];

    private const SOURCE_OVERRIDDEN = 'overridden';

    private const SOURCE_RESOLVED = 'resolved';

    private const SOURCE_RAW = 'raw';

    private const MAX_AMOUNT = 999999999999;

    public function ensureSimpleReviewDebitPlaceholder(TransactionProposal $proposal, ?User $actor): TransactionProposal
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $proposal->loadMissing('journalProposals');

        $hasDebit = $proposal->journalProposals
            ->contains(fn (JournalProposal $journalProposal): bool => $journalProposal->side === JournalProposal::SIDE_DEBIT);

        if ($hasDebit) {
            return $proposal;
        }

        if ($proposal->journalProposals->count() !== 1) {
            return $proposal;
        }

        $creditJournal = $proposal->journalProposals
            ->sortBy('line_order')
            ->first(fn (JournalProposal $journalProposal): bool => $journalProposal->side === JournalProposal::SIDE_CREDIT);

        if (! $creditJournal instanceof JournalProposal) {
            return $proposal;
        }

        return DB::transaction(function () use ($proposal, $creditJournal): TransactionProposal {
            $nextLineOrder = (int) $proposal->journalProposals->max('line_order') + 1;
            $isRevenueJournal = $creditJournal->account_name === '売上高';
            $taxCategory = $isRevenueJournal ? null : $this->simpleReviewDebitTaxCategory($proposal, $creditJournal);

            $proposal->journalProposals()->create([
                'line_order' => $nextLineOrder,
                'side' => JournalProposal::SIDE_DEBIT,
                'account_name' => null,
                'sub_account_name' => null,
                'amount' => $creditJournal->amount,
                'tax_category' => $taxCategory,
                'resolved_tax_type' => $isRevenueJournal
                    ? JournalEntry::TAX_TYPE_OUT_OF_SCOPE
                    : $this->simpleReviewDebitResolvedTaxType($taxCategory),
            ]);

            return $proposal->fresh(['journalProposals']);
        });
    }

    private function simpleReviewDebitTaxCategory(TransactionProposal $proposal, JournalProposal $creditJournal): ?string
    {
        if (is_string($creditJournal->tax_category) && $creditJournal->tax_category !== '') {
            return $creditJournal->tax_category;
        }

        $taxDetails = is_array($proposal->tax_details) ? $proposal->tax_details : [];

        foreach ($taxDetails as $taxDetail) {
            $taxCategory = $taxDetail['tax_category'] ?? null;

            if (is_string($taxCategory) && $taxCategory !== '') {
                return $taxCategory;
            }
        }

        $lineItems = is_array($proposal->line_items) ? $proposal->line_items : [];

        foreach ($lineItems as $lineItem) {
            $taxCategory = $lineItem['tax_category'] ?? null;

            if (is_string($taxCategory) && $taxCategory !== '') {
                return $taxCategory;
            }
        }

        return null;
    }

    private function simpleReviewDebitResolvedTaxType(?string $taxCategory): ?string
    {
        return match ($taxCategory) {
            null => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            TaxCategory::TAXABLE_10 => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            TaxCategory::REDUCED_8 => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
            TaxCategory::EXEMPT => JournalEntry::TAX_TYPE_EXEMPT,
            TaxCategory::OUT_OF_SCOPE => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            TaxCategory::ZERO_RATED => JournalEntry::TAX_TYPE_ZERO_RATED,
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function saveTransactionOverrides(TransactionProposal $proposal, array $overrides, ?User $actor): TransactionProposal
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $validated = $this->validateTransactionOverrides($overrides);
        $this->assertCounterpartyBelongsToBusinessUnit($proposal, $validated['counterparty_id'] ?? null);

        return DB::transaction(function () use ($proposal, $validated): TransactionProposal {
            $proposal->forceFill($this->buildOverrideUpdatePayload($validated, self::TRANSACTION_OVERRIDE_FIELDS))->save();

            return $proposal->refresh();
        });
    }

    /**
     * @param  list<string>  $fields
     */
    public function clearTransactionOverrides(TransactionProposal $proposal, array $fields, ?User $actor): TransactionProposal
    {
        $this->authorizeBusinessUnitAccess($proposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $validatedFields = $this->validateOverrideFields($fields, array_keys(self::TRANSACTION_OVERRIDE_FIELDS));

        return DB::transaction(function () use ($proposal, $validatedFields): TransactionProposal {
            $proposal->forceFill($this->buildClearOverridePayload($validatedFields, self::TRANSACTION_OVERRIDE_FIELDS))->save();

            return $proposal->refresh();
        });
    }

    /**
     * @param  array<string, mixed>  $overrides
     */
    public function saveJournalOverrides(JournalProposal $journalProposal, array $overrides, ?User $actor): JournalProposal
    {
        $this->authorizeBusinessUnitAccess($journalProposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $validated = $this->validateJournalOverrides($overrides);
        $this->assertSubAccountBelongsToBusinessUnit($journalProposal, $validated['sub_account_id'] ?? null);

        return DB::transaction(function () use ($journalProposal, $validated): JournalProposal {
            $journalProposal->forceFill($this->buildOverrideUpdatePayload($validated, self::JOURNAL_OVERRIDE_FIELDS))->save();

            return $journalProposal->refresh();
        });
    }

    /**
     * @param  list<string>  $fields
     */
    public function clearJournalOverrides(JournalProposal $journalProposal, array $fields, ?User $actor): JournalProposal
    {
        $this->authorizeBusinessUnitAccess($journalProposal, $actor, __('proposals.validation.business_unit_forbidden'));

        $validatedFields = $this->validateOverrideFields($fields, array_keys(self::JOURNAL_OVERRIDE_FIELDS));

        return DB::transaction(function () use ($journalProposal, $validatedFields): JournalProposal {
            $journalProposal->forceFill($this->buildClearOverridePayload($validatedFields, self::JOURNAL_OVERRIDE_FIELDS))->save();

            return $journalProposal->refresh();
        });
    }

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
            displayValue: $this->nullableString($journalProposal->sub_account_name ?? $journalProposal->account_name),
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

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validateTransactionOverrides(array $overrides): array
    {
        $this->assertAllowedOverrideKeys($overrides, array_keys(self::TRANSACTION_OVERRIDE_FIELDS));

        return Validator::make($overrides, [
            'date' => ['nullable', 'date_format:Y-m-d'],
            'description' => ['nullable', 'string', 'max:500'],
            'counterparty_id' => ['nullable', 'integer', 'exists:counterparties,id'],
            'counterparty_name' => ['nullable', 'string', 'max:200'],
            'counterparty_formal_name' => ['nullable', 'string', 'max:200'],
            'counterparty_invoice_number' => ['nullable', 'string', 'max:20'],
            'counterparty_invoice_status' => ['nullable', 'string', Rule::in(InvoiceRegistrationStatus::VALUES)],
        ])->validate();
    }

    /**
     * @param  array<string, mixed>  $overrides
     * @return array<string, mixed>
     */
    private function validateJournalOverrides(array $overrides): array
    {
        $this->assertAllowedOverrideKeys($overrides, array_keys(self::JOURNAL_OVERRIDE_FIELDS));

        return Validator::make($overrides, [
            'side' => ['nullable', 'string', Rule::in(JournalProposal::SIDES)],
            'sub_account_id' => ['nullable', 'integer', 'exists:sub_accounts,id'],
            'tax_type' => ['nullable', 'string', Rule::in(JournalEntry::USER_SELECTABLE_TAX_TYPES)],
            'amount' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
        ])->validate();
    }

    /**
     * @param  list<string>  $fields
     * @param  list<string>  $allowedFields
     * @return list<string>
     */
    private function validateOverrideFields(array $fields, array $allowedFields): array
    {
        Validator::make(['fields' => $fields], [
            'fields' => ['required', 'array', 'list', 'min:1'],
            'fields.*' => ['required', 'string', Rule::in($allowedFields)],
        ])->validate();

        return $fields;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  array<string, array{value: string, flag: string}>  $fieldMap
     * @return array<string, mixed>
     */
    private function buildOverrideUpdatePayload(array $values, array $fieldMap): array
    {
        $payload = [];

        foreach ($values as $field => $value) {
            $payload[$fieldMap[$field]['value']] = $value;
            $payload[$fieldMap[$field]['flag']] = true;
        }

        return $payload;
    }

    /**
     * @param  list<string>  $fields
     * @param  array<string, array{value: string, flag: string}>  $fieldMap
     * @return array<string, mixed>
     */
    private function buildClearOverridePayload(array $fields, array $fieldMap): array
    {
        $payload = [];

        foreach ($fields as $field) {
            $payload[$fieldMap[$field]['value']] = null;
            $payload[$fieldMap[$field]['flag']] = false;
        }

        return $payload;
    }

    /**
     * @param  array<string, mixed>  $values
     * @param  list<string>  $allowedFields
     */
    private function assertAllowedOverrideKeys(array $values, array $allowedFields): void
    {
        $unexpectedFields = array_diff(array_keys($values), $allowedFields);

        if ($unexpectedFields === []) {
            return;
        }

        throw ValidationException::withMessages([
            'overrides' => [__('proposals.validation.invalid_override_field')],
        ]);
    }

    private function assertCounterpartyBelongsToBusinessUnit(TransactionProposal $proposal, ?int $counterpartyId): void
    {
        if ($counterpartyId === null) {
            return;
        }

        $counterparty = Counterparty::find($counterpartyId);

        if (! $counterparty instanceof Counterparty || $counterparty->business_unit_id !== $proposal->resolveBusinessUnit()->id) {
            throw ValidationException::withMessages([
                'counterparty_id' => [__('proposals.validation.invalid_counterparty_override')],
            ]);
        }
    }

    private function assertSubAccountBelongsToBusinessUnit(JournalProposal $journalProposal, ?int $subAccountId): void
    {
        if ($subAccountId === null) {
            return;
        }

        $subAccount = SubAccount::find($subAccountId);

        if (! $subAccount instanceof SubAccount || $subAccount->resolveBusinessUnit()->id !== $journalProposal->resolveBusinessUnit()->id) {
            throw ValidationException::withMessages([
                'sub_account_id' => [__('proposals.validation.invalid_sub_account_override')],
            ]);
        }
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
