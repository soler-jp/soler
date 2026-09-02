<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use Database\Factories\CounterpartyAliasFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use LogicException;

class CounterpartyAlias extends Model implements ResolvesBusinessUnit
{
    public const SOURCE_MANUAL = 'manual';

    /** @use HasFactory<CounterpartyAliasFactory> */
    use HasFactory;

    protected $fillable = [
        'business_unit_id',
        'counterparty_id',
        'source',
        'normalized_key',
        'raw_pattern',
        'created_by',
    ];

    protected static function booted(): void
    {
        static::saving(function (CounterpartyAlias $alias): void {
            $alias->assertBusinessUnitConsistency();
        });
    }

    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function counterparty(): BelongsTo
    {
        return $this->belongsTo(Counterparty::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('businessUnit');

        return $this->businessUnit;
    }

    /**
     * counterparty.business_unit_id と alias.business_unit_id が一致することを保証する。
     * DB の複合外部キーでは表現できないため、モデル層で強制する。
     */
    protected function assertBusinessUnitConsistency(): void
    {
        $businessUnitId = $this->business_unit_id;
        $counterpartyId = $this->counterparty_id;

        if ($businessUnitId === null || $counterpartyId === null) {
            return;
        }

        $counterpartyBusinessUnitId = Counterparty::query()
            ->whereKey($counterpartyId)
            ->value('business_unit_id');

        if ($counterpartyBusinessUnitId === null) {
            throw new LogicException(sprintf(
                'CounterpartyAlias に存在しない counterparty_id=%d が指定されました。',
                $counterpartyId,
            ));
        }

        if ((int) $counterpartyBusinessUnitId !== (int) $businessUnitId) {
            throw new LogicException(sprintf(
                'CounterpartyAlias.business_unit_id=%d と Counterparty.business_unit_id=%d が一致しません。',
                $businessUnitId,
                $counterpartyBusinessUnitId,
            ));
        }
    }
}
