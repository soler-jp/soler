<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use Database\Factories\BankAccountFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class BankAccount extends Model implements ResolvesBusinessUnit
{
    public const OWNERSHIP_TYPE_BUSINESS = 'business';

    public const OWNERSHIP_TYPE_PERSONAL = 'personal';

    public const OWNERSHIP_TYPES = [
        self::OWNERSHIP_TYPE_BUSINESS,
        self::OWNERSHIP_TYPE_PERSONAL,
    ];

    /** @use HasFactory<BankAccountFactory> */
    use HasFactory;

    protected $fillable = [
        'business_unit_id',
        'sub_account_id',
        'name',
        'ownership_type',
        'display_name',
        'sort_order',
        'is_active',
    ];

    protected $casts = [
        'sort_order' => 'integer',
        'is_active' => 'boolean',
    ];

    public function isBusiness(): bool
    {
        return $this->ownership_type === self::OWNERSHIP_TYPE_BUSINESS;
    }

    public function isPersonal(): bool
    {
        return $this->ownership_type === self::OWNERSHIP_TYPE_PERSONAL;
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('businessUnit');

        return $this->businessUnit;
    }

    public function subAccount(): BelongsTo
    {
        return $this->belongsTo(SubAccount::class);
    }

    public function displayName(): string
    {
        $displayName = $this->display_name;

        if (is_string($displayName) && trim($displayName) !== '') {
            return $displayName;
        }

        return (string) $this->name;
    }
}
