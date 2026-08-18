<?php

namespace App\Models;

use App\Contracts\ResolvesBusinessUnit;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class FixedAsset extends Model implements ResolvesBusinessUnit
{
    use HasFactory;

    public const ASSET_CATEGORY_NEW_STANDARD_CAR = '新車-普通車';

    public const ASSET_CATEGORY_NEW_LIGHT_CAR = '新車-軽自動車';

    public const ASSET_CATEGORY_USED_STANDARD_CAR = '中古車-普通車';

    public const ASSET_CATEGORY_USED_LIGHT_CAR = '中古車-軽自動車';

    public const DEPRECIATION_METHOD_STRAIGHT_LINE = 'straight_line';

    protected $fillable = [
        'business_unit_id',
        'account_id',
        'name',
        'asset_category',
        'acquisition_date',
        'first_registration_date',
        'taxable_amount',
        'tax_amount',
        'useful_life',
        'depreciation_method',
        'acquisition_transaction_id',
        'is_disposed',
        'disposed_at',
        'disposal_amount',
        'disposal_account_id',
        'disposal_gain_loss_account_id',
    ];

    protected $casts = [
        'acquisition_date' => 'date',
        'first_registration_date' => 'date',
        'disposed_at' => 'date',
        'taxable_amount' => 'integer',
        'tax_amount' => 'integer',
        'useful_life' => 'integer',
        'disposal_amount' => 'integer',
        'is_disposed' => 'boolean',
    ];

    public function isNewStandardCar(): bool
    {
        return $this->asset_category === self::ASSET_CATEGORY_NEW_STANDARD_CAR;
    }

    public function isNewLightCar(): bool
    {
        return $this->asset_category === self::ASSET_CATEGORY_NEW_LIGHT_CAR;
    }

    public function isUsedStandardCar(): bool
    {
        return $this->asset_category === self::ASSET_CATEGORY_USED_STANDARD_CAR;
    }

    public function isUsedLightCar(): bool
    {
        return $this->asset_category === self::ASSET_CATEGORY_USED_LIGHT_CAR;
    }

    public function acquisitionCost(): Attribute
    {
        return Attribute::get(
            fn () => $this->taxable_amount + $this->tax_amount,
        );
    }

    // 所属する事業体
    public function businessUnit(): BelongsTo
    {
        return $this->belongsTo(BusinessUnit::class);
    }

    public function resolveBusinessUnit(): BusinessUnit
    {
        $this->loadMissing('businessUnit');

        return $this->businessUnit;
    }

    // 資産計上された勘定科目（例: 器具備品）
    public function account(): BelongsTo
    {
        return $this->belongsTo(Account::class);
    }

    // 売却時の振込先（例: 普通預金）
    public function disposalAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'disposal_account_id');
    }

    // 売却損益の処理先（例: 雑収入, 雑損失）
    public function disposalGainLossAccount(): BelongsTo
    {
        return $this->belongsTo(Account::class, 'disposal_gain_loss_account_id');
    }

    // 各年度の減価償却記録
    public function depreciationEntries(): HasMany
    {
        return $this->hasMany(DepreciationEntry::class);
    }

    /**
     * 当年度取得時に作成した取得仕訳。過年度取得資産では null。
     * TransactionRevisor で修正されると、この FK は元の (deactivated な) Transaction を指したままになる。
     * 現行の active な仕訳を取りたい場合は activeAcquisitionTransaction() を使う。
     */
    public function acquisitionTransaction(): BelongsTo
    {
        return $this->belongsTo(Transaction::class, 'acquisition_transaction_id');
    }

    /**
     * acquisition_transaction から revision chain を辿って、現行の active な仕訳を返す。
     * 修正されていなければ acquisitionTransaction と同じ。すべて無効化されていれば null。
     */
    public function activeAcquisitionTransaction(): ?Transaction
    {
        $transaction = $this->acquisitionTransaction;

        while ($transaction !== null && ! $transaction->is_active) {
            $transaction = $transaction->revision;
        }

        return $transaction;
    }

    /**
     * この資産に、active な取得仕訳・期首振替・記帳済み減価償却仕訳のいずれも
     * 紐付いていないか判定する。取得直後で何も記帳していない状態、または
     * すべての関連仕訳が revise で無効化されている状態で true。
     * revise 後の FK は元の deactivated な Transaction を指し得るため、
     * FK の単純な null 判定ではなく revision chain を辿って判定する。
     */
    public function hasNoActiveTransactions(): bool
    {
        if ($this->activeAcquisitionTransaction() !== null) {
            return false;
        }

        return $this->hasNoActiveDepreciationTransactions();
    }

    /**
     * 取得仕訳を除外して、active な期首振替・記帳済み減価償却仕訳のいずれも
     * 紐付いていないか判定する。取得仕訳は FixedAsset の更新経由で revise 可能な
     * ため、編集可否の判定では取得仕訳の有無を問わず、下流の仕訳だけを見る。
     */
    public function hasNoActiveDepreciationTransactions(): bool
    {
        $entries = $this->depreciationEntries()->with(['transaction', 'openingTransaction'])->get();

        foreach ($entries as $entry) {
            if ($entry->activeOpeningTransaction() !== null) {
                return false;
            }

            if ($entry->activeTransaction() !== null) {
                return false;
            }
        }

        return true;
    }

    /**
     * この資産の配下 DepreciationEntry に、ユーザーが明示的に残した手動調整の意図
     * (is_manually_adjusted=true または opening_balance_override が set) があるか判定する。
     * 仕訳は無くても手動調整が残っている状態で取得価額を変更・削除すると、
     * その意図が黙って壊れるため、Policy 側で hasNoActiveTransactions() と併用する想定。
     */
    public function hasManualAdjustments(): bool
    {
        return $this->depreciationEntries()
            ->where(function ($query) {
                $query->where('is_manually_adjusted', true)
                    ->orWhereNotNull('opening_balance_override');
            })
            ->exists();
    }

    /**
     * この資産の $fiscalYear における期首振替がまだ登録されていないか判定する。
     * FK は DepreciationEntry.opening_transaction_id に持つので、そちらに委譲する。
     * 対応する年度の DepreciationEntry が無ければ、期首振替の対象外扱いで false を返す。
     */
    public function needsInitialOpeningTransfer(FiscalYear $fiscalYear): bool
    {
        if ($this->acquisition_date === null) {
            return false;
        }

        if (! $this->acquisition_date->lt($fiscalYear->start_date)) {
            return false;
        }

        $entry = $this->depreciationEntries()
            ->where('fiscal_year_id', $fiscalYear->id)
            ->first();

        return $entry !== null && $entry->opening_transaction_id === null;
    }
}
