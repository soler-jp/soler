<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use App\Services\DepreciationService;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DepreciationEntry extends Model implements ResolvesBusinessUnit
{
    use HasFactory;

    protected $fillable = [
        'fiscal_year_id',
        'fixed_asset_id',
        'months',
        'ordinary_amount',
        'special_amount',
        'total_amount',
        'business_usage_ratio',
        'deductible_amount',
        'is_manually_adjusted',
        'opening_balance_override',
        'transaction_id',
        'opening_transaction_id',
    ];

    protected $casts = [
        'business_usage_ratio' => 'decimal:2',
        'is_manually_adjusted' => 'boolean',
        'opening_balance_override' => 'integer',
    ];

    // 対象の会計年度
    public function fiscalYear(): BelongsTo
    {
        return $this->belongsTo(FiscalYear::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('fiscalYear.businessUnit');

        return $this->fiscalYear->businessUnit;
    }

    // 対象の固定資産
    public function fixedAsset(): BelongsTo
    {
        return $this->belongsTo(FixedAsset::class);
    }

    // 記帳された仕訳
    public function transaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class);
    }

    /**
     * transaction から revision chain を辿って、現行の active な記帳仕訳を返す。
     * 修正されていなければ transaction と同じ。すべて無効化されていれば null。
     */
    public function activeTransaction(): ?Transaction
    {
        $transaction = $this->transaction;

        while ($transaction !== null && ! $transaction->is_active) {
            $transaction = $transaction->revision;
        }

        return $transaction;
    }

    /**
     * この年度の期首金額を計上した期首仕訳。
     * 過年度取得資産の初回登録 (registerInitialOpeningTransfer) または
     * 前年度からの繰越 (rollover) のどちらかで設定される。
     * TransactionRevisor で修正されると、この FK は元の (deactivated な) Transaction を指したままになる。
     * 現行の active な仕訳を取りたい場合は activeOpeningTransaction() を使う。
     */
    public function openingTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'opening_transaction_id');
    }

    /**
     * opening_transaction から revision chain を辿って、現行の active な期首振替を返す。
     * 修正されていなければ openingTransaction と同じ。すべて無効化されていれば null。
     */
    public function activeOpeningTransaction(): ?Transaction
    {
        $transaction = $this->openingTransaction;

        while ($transaction !== null && ! $transaction->is_active) {
            $transaction = $transaction->revision;
        }

        return $transaction;
    }

    /**
     * この年度で、対応する固定資産の期首振替をまだ登録していないか判定する。
     * 取得年度以前・当年取得の場合は false (そもそも期首振替の対象外)。
     */
    public function needsInitialOpeningTransfer(): bool
    {
        if ($this->opening_transaction_id !== null) {
            return false;
        }

        $asset = $this->fixedAsset;
        $fiscalYear = $this->fiscalYear;

        if ($asset === null || $fiscalYear === null) {
            return false;
        }

        if ($asset->acquisition_date === null) {
            return false;
        }

        return $asset->acquisition_date->lt($fiscalYear->start_date);
    }

    public function getAcquisitionYearMonthAttribute(): ?string
    {
        return $this->fixedAsset?->acquisition_date?->format('Y-m');
    }

    public function getDepreciationBaseAmountAttribute(): ?int
    {
        return $this->fixedAsset?->acquisition_cost;
    }

    public function getDepreciationMethodAttribute(): ?string
    {
        return $this->fixedAsset?->depreciation_method;
    }

    public function getUsefulLifeAttribute(): ?int
    {
        $usefulLife = $this->fixedAsset?->useful_life;

        if ($usefulLife === null) {
            return null;
        }

        return intdiv($usefulLife, 12);
    }

    public function getDepreciationRateAttribute(): ?string
    {
        $usefulLife = $this->fixedAsset?->useful_life;

        if ($usefulLife === null || $usefulLife <= 0) {
            return null;
        }

        return number_format(ceil((12 / $usefulLife) * 1000) / 1000, 3, '.', '');
    }

    public function getEndingUndepreciatedBalanceAttribute(): ?int
    {
        if ($this->fixedAsset === null || $this->fiscalYear === null) {
            return null;
        }

        return app(DepreciationService::class)->calculateEndingUndepreciatedBalance(
            $this->fixedAsset,
            $this->fiscalYear
        );
    }

    // 未記帳かどうかを判定（便利メソッド）
    public function isUnposted(): bool
    {
        return is_null($this->transaction_id);
    }

    public function isFactual(): bool
    {
        return ! $this->isUnposted() || $this->is_manually_adjusted;
    }

    /**
     * @param  array{total_amount?: int|string|null, deductible_amount?: int|string|null}  $amounts
     */
    public function adjust(array $amounts, ?User $actor): self
    {
        /** @var self $adjusted */
        $adjusted = app(DepreciationService::class)->adjustEntry($this, $amounts, $actor);

        return $adjusted;
    }
}
