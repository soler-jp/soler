<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use Database\Factories\JournalProposalFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class JournalProposal extends Model implements ResolvesBusinessUnit
{
    /** @use HasFactory<JournalProposalFactory> */
    use HasFactory;

    public const SIDE_DEBIT = 'debit';

    public const SIDE_CREDIT = 'credit';

    public const SIDES = [
        self::SIDE_DEBIT,
        self::SIDE_CREDIT,
    ];

    protected $fillable = [
        'transaction_proposal_id',
        'line_order',
        'side',
        'account_name',
        'sub_account_name',
        'amount',
        'tax_category',
        'resolved_sub_account_id',
        'resolved_tax_type',
        'overridden_side',
        'side_is_overridden',
        'overridden_sub_account_id',
        'sub_account_id_is_overridden',
        'overridden_tax_type',
        'tax_type_is_overridden',
        'overridden_amount',
        'amount_is_overridden',
    ];

    protected $casts = [
        'line_order' => 'integer',
        'amount' => 'integer',
        'side_is_overridden' => 'boolean',
        'sub_account_id_is_overridden' => 'boolean',
        'tax_type_is_overridden' => 'boolean',
        'overridden_amount' => 'integer',
        'amount_is_overridden' => 'boolean',
    ];

    public function transactionProposal(): BelongsTo
    {
        return $this->belongsTo(TransactionProposal::class);
    }

    public function resolvedSubAccount(): BelongsTo
    {
        return $this->belongsTo(SubAccount::class, 'resolved_sub_account_id');
    }

    public function overriddenSubAccount(): BelongsTo
    {
        return $this->belongsTo(SubAccount::class, 'overridden_sub_account_id');
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('transactionProposal.proposalBatch.businessUnit');

        return $this->transactionProposal->proposalBatch->businessUnit;
    }
}
