<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Models\BusinessUnit;
use App\Models\JournalProposal;
use App\Models\ProposalBatch;
use App\Models\TransactionProposal;
use App\Models\User;
use App\Support\TaxCategory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Throwable;

class ProposalBatchGenerator
{
    use AuthorizesBusinessUnitAccess;

    public function __construct(
        private ProposalResolver $proposalResolver,
    ) {}

    private const FORMAT = 'soler-journal-proposal';

    private const VERSION = 2;

    private const MAX_BATCH_BYTES = 5 * 1024 * 1024;

    private const MAX_SOURCE_METADATA_BYTES = 10 * 1024;

    private const MAX_RECEIPT_METADATA_BYTES = 100 * 1024;

    private const MAX_AMOUNT = 999999999999;

    private const INVOICE_STATUS_REGISTERED = 'registered';

    private const INVOICE_STATUS_NOT_REGISTERED = 'not_registered';

    private const INVOICE_STATUS_UNKNOWN = 'unknown';

    private const INVOICE_STATUSES = [
        self::INVOICE_STATUS_REGISTERED,
        self::INVOICE_STATUS_NOT_REGISTERED,
        self::INVOICE_STATUS_UNKNOWN,
    ];

    /**
     * @param  array<string, mixed>  $payload
     */
    public function generate(BusinessUnit $businessUnit, array $payload, ?User $actor): ProposalBatch
    {
        $this->authorizeBusinessUnitAccess($businessUnit, $actor, __('proposals.validation.business_unit_forbidden'));

        $validated = $this->validatePayload($payload);

        $batch = ProposalBatch::query()->make([
            'business_unit_id' => $businessUnit->id,
            'source_type' => $validated['source']['type'],
            'source_metadata' => $validated['source']['metadata'] ?? null,
            'raw_payload' => $payload,
            'status' => ProposalBatch::STATUS_PROCESSING,
            'created_by' => $actor?->id,
        ]);

        try {
            $batch->save();

            DB::transaction(function () use ($actor, $batch, $validated): void {
                foreach ($validated['transactions'] as $index => $transaction) {
                    $proposal = $batch->transactionProposals()->create([
                        'line_order' => $index + 1,
                        'date' => $transaction['date'],
                        'description' => $transaction['description'] ?? null,
                        'total_amount' => $transaction['total_amount'] ?? null,
                        'counterparty_snapshot' => $transaction['counterparty'] ?? null,
                        'tax_details' => $transaction['tax_details'] ?? null,
                        'line_items' => $transaction['line_items'] ?? null,
                        'receipt_metadata' => $transaction['receipt_metadata'] ?? null,
                        'memo' => $transaction['memo'] ?? null,
                        'status' => TransactionProposal::STATUS_UNREVIEWED,
                    ]);

                    foreach ($transaction['entries'] as $entryIndex => $entry) {
                        $proposal->journalProposals()->create([
                            'line_order' => $entryIndex + 1,
                            'side' => $entry['side'],
                            'account_name' => $entry['account_name'] ?? null,
                            'sub_account_name' => $entry['sub_account_name'] ?? null,
                            'amount' => $entry['amount'],
                            'tax_category' => $entry['tax_category'] ?? null,
                        ]);
                    }

                    $this->proposalResolver->resolve($proposal, $actor);
                }

                $batch->forceFill([
                    'status' => ProposalBatch::STATUS_REVIEWING,
                ])->save();
            });
        } catch (Throwable $throwable) {
            $this->markBatchAsFailed($batch, $throwable);

            throw $throwable;
        }

        $batch->load('transactionProposals.journalProposals');

        return $batch;
    }

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    private function validatePayload(array $payload): array
    {
        $validated = Validator::make($payload, $this->payloadRules(), [], $this->validationAttributes())
            ->validate();

        $this->ensurePayloadSizeWithinLimit($payload);
        $this->ensureMetadataSizeWithinLimit(
            $validated['source']['metadata'] ?? null,
            self::MAX_SOURCE_METADATA_BYTES,
            'source.metadata',
        );

        foreach ($validated['transactions'] as $index => $transaction) {
            $this->ensureMetadataSizeWithinLimit(
                $transaction['receipt_metadata'] ?? null,
                self::MAX_RECEIPT_METADATA_BYTES,
                "transactions.$index.receipt_metadata",
            );
        }

        return $validated;
    }

    /**
     * @return array<string, array<int, mixed>>
     */
    private function payloadRules(): array
    {
        return [
            'format' => ['required', 'string', 'in:'.self::FORMAT],
            'version' => ['required', 'integer', 'in:'.self::VERSION],
            'source' => ['required', 'array:type,metadata'],
            'source.type' => ['required', 'string', Rule::in(ProposalBatch::SOURCE_TYPES)],
            'source.metadata' => ['nullable', 'array'],
            'transactions' => ['required', 'array', 'list', 'min:1', 'max:100'],
            'transactions.*' => ['required', 'array:date,description,counterparty,total_amount,entries,tax_details,line_items,receipt_metadata,memo'],
            'transactions.*.date' => ['required', 'date_format:Y-m-d', 'after_or_equal:1900-01-01', 'before_or_equal:2100-12-31'],
            'transactions.*.description' => ['nullable', 'string', 'max:500'],
            'transactions.*.counterparty' => ['nullable', 'array:name,formal_name,invoice_number,invoice_status'],
            'transactions.*.counterparty.name' => ['required_with:transactions.*.counterparty', 'string', 'max:200'],
            'transactions.*.counterparty.formal_name' => ['nullable', 'string', 'max:200'],
            'transactions.*.counterparty.invoice_number' => ['nullable', 'string', 'max:20'],
            'transactions.*.counterparty.invoice_status' => ['nullable', 'string', Rule::in(self::INVOICE_STATUSES)],
            'transactions.*.total_amount' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'transactions.*.entries' => ['required', 'array', 'list', 'min:1', 'max:20'],
            'transactions.*.entries.*' => ['required', 'array:side,account_name,sub_account_name,amount,tax_category'],
            'transactions.*.entries.*.side' => ['required', 'string', Rule::in(JournalProposal::SIDES)],
            'transactions.*.entries.*.account_name' => ['nullable', 'string', 'max:100'],
            'transactions.*.entries.*.sub_account_name' => ['nullable', 'string', 'max:100'],
            'transactions.*.entries.*.amount' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'transactions.*.entries.*.tax_category' => ['nullable', 'string', Rule::in(TaxCategory::VALUES)],
            'transactions.*.tax_details' => ['nullable', 'array', 'list', 'max:10'],
            'transactions.*.tax_details.*' => ['required', 'array:tax_category,taxable_amount,tax_amount'],
            'transactions.*.tax_details.*.tax_category' => ['required', 'string', Rule::in(TaxCategory::VALUES)],
            'transactions.*.tax_details.*.taxable_amount' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'transactions.*.tax_details.*.tax_amount' => ['nullable', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'transactions.*.line_items' => ['nullable', 'array', 'list', 'max:100'],
            'transactions.*.line_items.*' => ['required', 'array:description,amount,tax_category'],
            'transactions.*.line_items.*.description' => ['required', 'string', 'max:200'],
            'transactions.*.line_items.*.amount' => ['required', 'integer', 'min:0', 'max:'.self::MAX_AMOUNT],
            'transactions.*.line_items.*.tax_category' => ['nullable', 'string', Rule::in(TaxCategory::VALUES)],
            'transactions.*.receipt_metadata' => ['nullable', 'array'],
            'transactions.*.memo' => ['nullable', 'string', 'max:2000'],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function validationAttributes(): array
    {
        return [
            'format' => __('proposals.fields.format'),
            'version' => __('proposals.fields.version'),
            'source' => __('proposals.fields.source'),
            'source.type' => __('proposals.fields.source_type'),
            'source.metadata' => __('proposals.fields.source_metadata'),
            'transactions' => __('proposals.fields.transactions'),
            'transactions.*.date' => __('proposals.fields.transaction_date'),
            'transactions.*.description' => __('proposals.fields.transaction_description'),
            'transactions.*.counterparty' => __('proposals.fields.counterparty'),
            'transactions.*.counterparty.name' => __('proposals.fields.counterparty_name'),
            'transactions.*.counterparty.formal_name' => __('proposals.fields.counterparty_formal_name'),
            'transactions.*.counterparty.invoice_number' => __('proposals.fields.counterparty_invoice_number'),
            'transactions.*.counterparty.invoice_status' => __('proposals.fields.counterparty_invoice_status'),
            'transactions.*.total_amount' => __('proposals.fields.transaction_total_amount'),
            'transactions.*.entries' => __('proposals.fields.entries'),
            'transactions.*.entries.*.side' => __('proposals.fields.entry_side'),
            'transactions.*.entries.*.account_name' => __('proposals.fields.entry_account_name'),
            'transactions.*.entries.*.sub_account_name' => __('proposals.fields.entry_sub_account_name'),
            'transactions.*.entries.*.amount' => __('proposals.fields.entry_amount'),
            'transactions.*.entries.*.tax_category' => __('proposals.fields.entry_tax_category'),
            'transactions.*.tax_details' => __('proposals.fields.tax_details'),
            'transactions.*.tax_details.*.tax_category' => __('proposals.fields.tax_detail_tax_category'),
            'transactions.*.tax_details.*.taxable_amount' => __('proposals.fields.tax_detail_taxable_amount'),
            'transactions.*.tax_details.*.tax_amount' => __('proposals.fields.tax_detail_tax_amount'),
            'transactions.*.line_items' => __('proposals.fields.line_items'),
            'transactions.*.line_items.*.description' => __('proposals.fields.line_item_description'),
            'transactions.*.line_items.*.amount' => __('proposals.fields.line_item_amount'),
            'transactions.*.line_items.*.tax_category' => __('proposals.fields.line_item_tax_category'),
            'transactions.*.receipt_metadata' => __('proposals.fields.receipt_metadata'),
            'transactions.*.memo' => __('proposals.fields.memo'),
        ];
    }

    /**
     * @param  array<string, mixed>  $payload
     */
    private function ensurePayloadSizeWithinLimit(array $payload): void
    {
        $this->ensureMetadataSizeWithinLimit($payload, self::MAX_BATCH_BYTES, 'payload');
    }

    private function ensureMetadataSizeWithinLimit(mixed $value, int $maxBytes, string $attribute): void
    {
        if ($value === null) {
            return;
        }

        $encoded = json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        $bytes = strlen($encoded === false ? '' : $encoded);

        if ($bytes <= $maxBytes) {
            return;
        }

        throw ValidationException::withMessages([
            $attribute => [__('proposals.validation.json_too_large', [
                'max_kb' => (string) intdiv($maxBytes, 1024),
            ])],
        ]);
    }

    private function markBatchAsFailed(ProposalBatch $batch, Throwable $throwable): void
    {
        if (! $batch->exists) {
            return;
        }

        $sourceMetadata = is_array($batch->source_metadata) ? $batch->source_metadata : [];
        $errorPayload = [
            'message' => $throwable->getMessage(),
        ];

        try {
            $batch->forceFill([
                'status' => ProposalBatch::STATUS_FAILED,
                'source_metadata' => array_merge($sourceMetadata, [
                    '_soler_error' => $errorPayload,
                ]),
            ])->save();
        } catch (Throwable) {
            // Prefer the original exception from generation flow.
        }
    }
}
