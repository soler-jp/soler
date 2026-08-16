<?php

namespace Tests\Unit;

use App\Models\DepreciationEntry;
use App\Models\FiscalYear;
use App\Models\FixedAsset;
use App\Models\Transaction;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FixedAssetTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function factoryは車両運搬具として整合した固定資産を作成する()
    {
        $fixedAsset = FixedAsset::factory()->create();

        $this->assertSame('車両運搬具', $fixedAsset->account->name);
        $this->assertSame($fixedAsset->business_unit_id, $fixedAsset->account->business_unit_id);
        $this->assertSame('新車-普通車', $fixedAsset->asset_category);
        $this->assertNull($fixedAsset->first_registration_date);
        $this->assertSame(2_200_000, $fixedAsset->acquisition_cost);
        $this->assertSame(72, $fixedAsset->useful_life);
        $this->assertFalse($fixedAsset->is_disposed);
    }

    #[Test]
    public function 普通車カテゴリならis_new_standard_carがtrueになる()
    {
        $fixedAsset = FixedAsset::factory()->create([
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR,
        ]);

        $this->assertTrue($fixedAsset->isNewStandardCar());
        $this->assertFalse($fixedAsset->isNewLightCar());
        $this->assertFalse($fixedAsset->isUsedStandardCar());
        $this->assertFalse($fixedAsset->isUsedLightCar());
    }

    #[Test]
    public function 軽自動車カテゴリならis_new_light_carがtrueになる()
    {
        $fixedAsset = FixedAsset::factory()->create([
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
            'useful_life' => 48,
        ]);

        $this->assertFalse($fixedAsset->isNewStandardCar());
        $this->assertTrue($fixedAsset->isNewLightCar());
        $this->assertFalse($fixedAsset->isUsedStandardCar());
        $this->assertFalse($fixedAsset->isUsedLightCar());
    }

    #[Test]
    public function 中古普通車カテゴリならis_used_standard_carがtrueになる()
    {
        $fixedAsset = FixedAsset::factory()->create([
            'asset_category' => FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
            'useful_life' => 48,
        ]);

        $this->assertFalse($fixedAsset->isNewStandardCar());
        $this->assertFalse($fixedAsset->isNewLightCar());
        $this->assertTrue($fixedAsset->isUsedStandardCar());
        $this->assertFalse($fixedAsset->isUsedLightCar());
    }

    #[Test]
    public function 中古軽自動車カテゴリならis_used_light_carがtrueになる()
    {
        $fixedAsset = FixedAsset::factory()->create([
            'asset_category' => FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR,
            'useful_life' => 24,
        ]);

        $this->assertFalse($fixedAsset->isNewStandardCar());
        $this->assertFalse($fixedAsset->isNewLightCar());
        $this->assertFalse($fixedAsset->isUsedStandardCar());
        $this->assertTrue($fixedAsset->isUsedLightCar());
    }

    #[Test]
    public function has_no_active_transactionsは仕訳が一切ない場合にtrueを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);

        $this->assertTrue($asset->hasNoActiveTransactions());
    }

    #[Test]
    public function has_no_active_transactionsはactiveな取得仕訳がある場合にfalseを返す()
    {
        $asset = FixedAsset::factory()->create();
        $transaction = Transaction::factory()->create(['is_active' => true]);
        $asset->update(['acquisition_transaction_id' => $transaction->id]);

        $this->assertFalse($asset->fresh()->hasNoActiveTransactions());
    }

    #[Test]
    public function has_no_active_transactionsは取得仕訳のchainが全てinactiveならtrueを返す()
    {
        $asset = FixedAsset::factory()->create();
        $original = Transaction::factory()->create(['is_active' => false]);
        $asset->update(['acquisition_transaction_id' => $original->id]);

        $this->assertTrue($asset->fresh()->hasNoActiveTransactions());
    }

    #[Test]
    public function has_no_active_transactionsはactiveな期首振替がある場合にfalseを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);
        $fiscalYear = FiscalYear::factory()->create();
        $opening = Transaction::factory()->create(['is_active' => true]);

        DepreciationEntry::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $asset->id,
            'opening_transaction_id' => $opening->id,
        ]);

        $this->assertFalse($asset->fresh()->hasNoActiveTransactions());
    }

    #[Test]
    public function has_no_active_transactionsは期首振替のchainが全てinactiveならtrueを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);
        $fiscalYear = FiscalYear::factory()->create();
        $opening = Transaction::factory()->create(['is_active' => false]);

        DepreciationEntry::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $asset->id,
            'opening_transaction_id' => $opening->id,
        ]);

        $this->assertTrue($asset->fresh()->hasNoActiveTransactions());
    }

    #[Test]
    public function has_no_active_transactionsは記帳済みの減価償却仕訳がactiveならfalseを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);
        $fiscalYear = FiscalYear::factory()->create();
        $depreciationTx = Transaction::factory()->create(['is_active' => true]);

        DepreciationEntry::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $asset->id,
            'transaction_id' => $depreciationTx->id,
        ]);

        $this->assertFalse($asset->fresh()->hasNoActiveTransactions());
    }

    #[Test]
    public function has_no_active_transactionsは減価償却仕訳のchainが全てinactiveならtrueを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);
        $fiscalYear = FiscalYear::factory()->create();
        $depreciationTx = Transaction::factory()->create(['is_active' => false]);

        DepreciationEntry::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $asset->id,
            'transaction_id' => $depreciationTx->id,
        ]);

        $this->assertTrue($asset->fresh()->hasNoActiveTransactions());
    }

    #[Test]
    public function has_manual_adjustmentsはentryが無ければfalseを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);

        $this->assertFalse($asset->hasManualAdjustments());
    }

    #[Test]
    public function has_manual_adjustmentsはis_manually_adjustedのentryがあればtrueを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);
        $fiscalYear = FiscalYear::factory()->create();

        DepreciationEntry::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $asset->id,
            'is_manually_adjusted' => true,
        ]);

        $this->assertTrue($asset->fresh()->hasManualAdjustments());
    }

    #[Test]
    public function has_manual_adjustmentsはopening_balance_overrideのentryがあればtrueを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);
        $fiscalYear = FiscalYear::factory()->create();

        DepreciationEntry::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $asset->id,
            'opening_balance_override' => 100_000,
        ]);

        $this->assertTrue($asset->fresh()->hasManualAdjustments());
    }

    #[Test]
    public function has_manual_adjustmentsは調整の無いentryだけならfalseを返す()
    {
        $asset = FixedAsset::factory()->create(['acquisition_transaction_id' => null]);
        $fiscalYear = FiscalYear::factory()->create();

        DepreciationEntry::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $asset->id,
            'is_manually_adjusted' => false,
            'opening_balance_override' => null,
        ]);

        $this->assertFalse($asset->fresh()->hasManualAdjustments());
    }
}
