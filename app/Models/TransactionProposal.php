<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use Database\Factories\TransactionProposalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class TransactionProposal extends Model implements ResolvesBusinessUnit
{
    /** @use HasFactory<TransactionProposalFactory> */
    use HasFactory;

    public const STATUS_UNREVIEWED = 'unreviewed';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_DUPLICATE = 'duplicate';

    public const STATUS_IGNORED = 'ignored';

    public const STATUSES = [
        self::STATUS_UNREVIEWED,
        self::STATUS_APPROVED,
        self::STATUS_REJECTED,
        self::STATUS_DUPLICATE,
        self::STATUS_IGNORED,
    ];

    protected $fillable = [
        'proposal_batch_id',
        'line_order',
        'fiscal_year_id',
        'date',
        'description',
        'total_amount',
        'counterparty_snapshot',
        'tax_details',
        'line_items',
        'receipt_metadata',
        'memo',
        'resolved_counterparty_id',
        'overridden_date',
        'date_is_overridden',
        'overridden_description',
        'description_is_overridden',
        'overridden_counterparty_id',
        'counterparty_id_is_overridden',
        'overridden_counterparty_name',
        'counterparty_name_is_overridden',
        'overridden_counterparty_formal_name',
        'counterparty_formal_name_is_overridden',
        'overridden_counterparty_invoice_number',
        'counterparty_invoice_number_is_overridden',
        'overridden_counterparty_invoice_status',
        'counterparty_invoice_status_is_overridden',
        'status',
        'transaction_id',
        'reviewed_by',
        'reviewed_at',
    ];

    protected $casts = [
        'line_order' => 'integer',
        'date' => 'date',
        'total_amount' => 'integer',
        'counterparty_snapshot' => 'json:unicode',
        'tax_details' => 'json:unicode',
        'line_items' => 'json:unicode',
        'receipt_metadata' => 'json:unicode',
        'overridden_date' => 'date',
        'date_is_overridden' => 'boolean',
        'description_is_overridden' => 'boolean',
        'counterparty_id_is_overridden' => 'boolean',
        'counterparty_name_is_overridden' => 'boolean',
        'counterparty_formal_name_is_overridden' => 'boolean',
        'counterparty_invoice_number_is_overridden' => 'boolean',
        'counterparty_invoice_status_is_overridden' => 'boolean',
        'reviewed_at' => 'datetime',
    ];

    public function proposalBatch(): BelongsTo
    {
        return $this->belongsTo(ProposalBatch::class);
    }

    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function resolvedCounterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'resolved_counterparty_id');
    }

    public function overriddenCounterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class, 'overridden_counterparty_id');
    }

    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }

    public function journalProposals(): HasMany
    {
        return $this->hasMany(JournalProposal::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('proposalBatch.businessUnit');

        return $this->proposalBatch->businessUnit;
    }
}
