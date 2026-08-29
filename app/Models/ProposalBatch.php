<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use Database\Factories\ProposalBatchFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ProposalBatch extends Model implements ResolvesBusinessUnit
{
    /** @use HasFactory<ProposalBatchFactory> */
    use HasFactory;

    public const SOURCE_TYPE_RECEIPT_LLM = 'receipt_llm';

    public const SOURCE_TYPE_INVOICE_LLM = 'invoice_llm';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_REVIEWING = 'reviewing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const SOURCE_TYPES = [
        self::SOURCE_TYPE_RECEIPT_LLM,
        self::SOURCE_TYPE_INVOICE_LLM,
    ];

    public const STATUSES = [
        self::STATUS_PROCESSING,
        self::STATUS_REVIEWING,
        self::STATUS_COMPLETED,
        self::STATUS_FAILED,
    ];

    protected $fillable = [
        'business_unit_id',
        'source_type',
        'source_metadata',
        'raw_payload',
        'status',
        'created_by',
    ];

    protected $casts = [
        'source_metadata' => 'json:unicode',
        'raw_payload' => 'json:unicode',
    ];

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function transactionProposals(): HasMany
    {
        return $this->hasMany(TransactionProposal::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('businessUnit');

        return $this->businessUnit;
    }
}
