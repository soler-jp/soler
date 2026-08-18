<?php

namespace Tests\Feature;

use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\FiscalYearRollover;
use App\Services\TransactionRevisor;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DepreciationServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 去年取得した車を登録対象年度に登録すると例外になる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $summaryBefore = $fiscalYear->calculateSummary();

        try {
            app(DepreciationService::class)->registerNewStandardCar(
                $fiscalYear,
                $paymentSubAccount,
                [
                    'name' => '去年取得のPRIUS',
                    'acquisition_date' => '2024-10-03',
                    'taxable_amount' => 3_000_000,
                    'tax_amount' => 300_000,
                ],
                [
                    'date' => '2024-10-03',
                    'description' => '去年取得のPRIUSを購入',
                ],
                actor: $user,
            );

            $this->fail('Expected InvalidArgumentException was not thrown.');
        } catch (\InvalidArgumentException $exception) {
            $this->assertSame($summaryBefore, $fiscalYear->calculateSummary());
            $this->assertDatabaseMissing('fixed_assets', [
                'name' => '去年取得のPRIUS',
            ]);
            $this->assertDatabaseMissing('transactions', [
                'fiscal_year_id' => $fiscalYear->id,
                'description' => '去年取得のPRIUSを購入',
            ]);
        }
    }

    #[Test]
    public function register_fixed_assetでallow_registrationを付けると去年取得の車を強制登録できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', '車両運搬具');
            })
            ->firstOrFail();

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $summaryBefore = $fiscalYear->calculateSummary();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '去年取得のN-BOX',
                'asset_category' => '新車-軽自動車',
                'acquisition_date' => '2024-10-03',
                'taxable_amount' => 2_000_000,
                'tax_amount' => 200_000,
                'useful_life' => 48,
                'depreciation_method' => 'straight_line',
            ],
            [
                'date' => '2024-10-03',
                'description' => '去年取得のN-BOXを購入',
            ],
            true,
            actor: $user,
        );

        $this->assertModelExists($fixedAsset);
        $this->assertDatabaseMissing('transactions', [
            'fiscal_year_id' => $fiscalYear->id,
            'description' => '去年取得のN-BOXを購入',
        ]);
        $this->assertSame($summaryBefore, $fiscalYear->calculateSummary());
    }

    #[Test]
    public function 登録年度しか_fiscal_yearがない場合は存在する年度分だけ_entryが作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2024,
            $paymentSubAccount,
            [
                'name' => '過年度取得の軽自動車',
                'acquisition_date' => '2022-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            [
                'date' => '2024-01-01',
                'description' => '過年度取得の軽自動車を登録',
            ],
            true,
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        $this->assertSame(1, DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->count());
        $this->assertSame($fiscalYear2024->id, $entry->fiscal_year_id);
        $this->assertSame(12, $entry->months);
        $this->assertSame(330_000, $entry->ordinary_amount);
        $this->assertSame(330_000, $entry->total_amount);
        $this->assertSame(330_000, $entry->deductible_amount);
    }

    #[Test]
    public function 過去の_fiscal_yearがある場合は存在する年度分の_entryが作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);
        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2024,
            $paymentSubAccount,
            [
                'name' => '過年度取得の軽自動車',
                'acquisition_date' => '2022-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            [
                'date' => '2024-01-01',
                'description' => '過年度取得の軽自動車を登録',
            ],
            true,
            actor: $user,
        );

        $entries = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)
            ->orderBy('fiscal_year_id')
            ->get()
            ->keyBy('fiscal_year_id');

        $this->assertSame(2, $entries->count());
        $this->assertDatabaseMissing('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $unit->fiscalYears()->where('year', 2022)->value('id'),
        ]);
        $this->assertSame(12, $entries[$fiscalYear2023->id]->months);
        $this->assertSame(330_000, $entries[$fiscalYear2023->id]->ordinary_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2023->id]->total_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2023->id]->deductible_amount);
        $this->assertSame(12, $entries[$fiscalYear2024->id]->months);
        $this->assertSame(330_000, $entries[$fiscalYear2024->id]->ordinary_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2024->id]->total_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2024->id]->deductible_amount);
    }

    #[Test]
    public function 後から_fiscal_yearを作成するとその年度の_entryが自動で補完される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => '後から年度が増える軽自動車',
                'acquisition_date' => '2025-10-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            [
                'date' => '2025-10-01',
                'description' => '後から年度が増える軽自動車を登録',
            ],
            actor: $user,
        );

        $this->assertSame(1, DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->count());

        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);

        $entries = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)
            ->orderBy('fiscal_year_id')
            ->get()
            ->keyBy('fiscal_year_id');

        $this->assertSame(2, $entries->count());
        $this->assertSame($fiscalYear2025->id, $entries->keys()->first());
        $this->assertSame($fiscalYear2026->id, $entries->keys()->last());
        $this->assertSame(3, $entries[$fiscalYear2025->id]->months);
        $this->assertSame(82_500, $entries[$fiscalYear2025->id]->ordinary_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2026->id]->ordinary_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2026->id]->total_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2026->id]->deductible_amount);

        app(DepreciationService::class)->prepareEntriesFor($fiscalYear2026, $user);

        $this->assertSame(
            2,
            DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->count()
        );
    }

    #[Test]
    public function 年の途中で取得した軽自動車は取得月から年末までの_monthsで_entryが作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear2022 = $unit->createFiscalYear(2022, $user);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);
        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2024,
            $paymentSubAccount,
            [
                'name' => '年の途中取得の軽自動車',
                'acquisition_date' => '2022-10-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            [
                'date' => '2024-01-01',
                'description' => '年の途中取得の軽自動車を登録',
            ],
            true,
            actor: $user,
        );

        $entries = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)
            ->orderBy('fiscal_year_id')
            ->get()
            ->keyBy('fiscal_year_id');

        $this->assertSame(3, $entries->count());
        $this->assertSame(3, $entries[$fiscalYear2022->id]->months);
        $this->assertSame(82_500, $entries[$fiscalYear2022->id]->ordinary_amount);
        $this->assertSame(82_500, $entries[$fiscalYear2022->id]->total_amount);
        $this->assertSame(82_500, $entries[$fiscalYear2022->id]->deductible_amount);
        $this->assertSame(12, $entries[$fiscalYear2023->id]->months);
        $this->assertSame(330_000, $entries[$fiscalYear2023->id]->ordinary_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2023->id]->total_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2023->id]->deductible_amount);
        $this->assertSame(12, $entries[$fiscalYear2024->id]->months);
        $this->assertSame(330_000, $entries[$fiscalYear2024->id]->ordinary_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2024->id]->total_amount);
        $this->assertSame(330_000, $entries[$fiscalYear2024->id]->deductible_amount);
    }

    #[Test]
    public function 固定資産を登録すると取得仕訳も同時に登録される_免税事業者()
    {
        $user = User::factory()->create();

        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);

        $fiscalYear = $unit->createFiscalYear(2023, $user);

        // 免税事業者, 税込価格
        $fiscalYear->update(['is_taxable_supplier' => false]);
        $fiscalYear->update(['is_tax_exclusive' => false]);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', '機械装置');
            })
            ->first();

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->first();

        $fixedAssetData = [
            'name' => 'ノートPC',
            'asset_category' => 'furniture_fixtures',
            'acquisition_date' => '2023-06-01',
            'taxable_amount' => 150000,
            'tax_type' => 'taxable_purchases_10',
            'tax_amount' => 15000,
            'depreciation_method' => 'straight_line',
            'useful_life' => 36,
        ];

        $transactionData = [
            'date' => '2023-06-01',
            'description' => 'ノートPCを購入',
        ];

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            $fixedAssetData,
            $transactionData,
            actor: $user,
        );

        $this->assertDatabaseHas('fixed_assets', [
            'name' => 'ノートPC',
            'business_unit_id' => $unit->id,
            'taxable_amount' => 150000,
            'tax_amount' => 15000,
        ]);

        $this->assertSame(165000, $fixedAsset->acquisition_cost);

        $this->assertDatabaseHas('transactions', [
            'description' => 'ノートPCを購入',
            'fiscal_year_id' => $fiscalYear->id,
        ]);

        $this->assertDatabaseHas('depreciation_entries', [
            'fiscal_year_id' => $fiscalYear->id,
            'fixed_asset_id' => $fixedAsset->id,
            'months' => 7,
            'ordinary_amount' => 32148,
            'special_amount' => 0,
            'total_amount' => 32148,
            'business_usage_ratio' => 1.00,
            'deductible_amount' => 32148,
            'transaction_id' => null,
        ]);

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->first();
        $this->assertNotNull($entry);
        $this->assertTrue($entry->isUnposted());

        $transaction = Transaction::where('description', 'ノートPCを購入')->first();
        $this->assertCount(2, $transaction->journalEntries);

        $this->assertTrue(
            $transaction->journalEntries->contains(
                fn ($e) => $e->type === 'debit' &&
                    $e->sub_account_id === $assetSubAccount->id &&
                    $e->net_amount === 165000
            )
        );

        $this->assertTrue(
            $transaction->journalEntries->contains(
                fn ($e) => $e->type === 'credit' &&
                    $e->sub_account_id === $paymentSubAccount->id &&
                    $e->net_amount === 165000
            )
        );

        $this->assertSame($transaction->id, (int) $fixedAsset->fresh()->acquisition_transaction_id);
    }

    #[Test]
    public function 過年度取得資産はacquisition_transaction_idが_null(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        // 過年度 (2024) 取得の軽自動車を 2025 に登録
        $asset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => '過年度取得の軽自動車',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => '過年度取得の軽自動車 (取得仕訳は作成しない)'],
            true,
            actor: $user,
        );

        $this->assertNull($asset->fresh()->acquisition_transaction_id);
    }

    #[Test]
    public function active_acquisition_transactionはrevision_chainを辿って現行のactiveを返す(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->getSubAccountByName('機械装置', '機械装置');
        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $asset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'active取得仕訳テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => 'active取得仕訳テスト資産の取得'],
            actor: $user,
        );

        $originalTransaction = $asset->fresh()->acquisitionTransaction;
        $this->assertNotNull($originalTransaction);
        $this->assertTrue($originalTransaction->is_active);

        // 取得仕訳は本来 TransactionRevisor による直接 revise は serviceLockedReason で
        // ブロックされる (FixedAsset 更新経由でのみ変更可能な設計)。本テストは
        // activeAcquisitionTransaction が revision chain を辿ることを検証するのが目的なので、
        // 内部サービス相当の bypass で revise 状態を作る。
        $revised = app(TransactionRevisor::class)->revise(
            $originalTransaction,
            $user,
            [
                'transaction' => ['revision_reason' => '摘要を修正'],
                'journal_entries' => $originalTransaction->journalEntries->map(fn ($je) => [
                    'sub_account_id' => $je->sub_account_id,
                    'type' => $je->type,
                    'net_amount' => (int) $je->net_amount,
                ])->all(),
            ],
            bypassServiceLock: true,
        );

        $asset->refresh();

        // FK は元の (deactivated な) transaction を指したまま
        $this->assertSame($originalTransaction->id, (int) $asset->acquisition_transaction_id);
        $this->assertFalse($originalTransaction->fresh()->is_active);

        // activeAcquisitionTransaction は revision chain を辿って現行の active を返す
        $active = $asset->activeAcquisitionTransaction();
        $this->assertNotNull($active);
        $this->assertSame($revised->id, $active->id);
        $this->assertTrue($active->is_active);
    }

    #[Test]
    public function 普通車カテゴリで登録すると耐用年数72ヶ月で償却予定が作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => 'PRIUS',
                'acquisition_date' => '2025-10-03',
                'taxable_amount' => 30_000_000,
                'tax_amount' => 0,
            ],
            [
                'date' => '2025-10-03',
                'description' => 'PRIUSを購入',
            ],
            actor: $user,
        );

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $fixedAsset->id,
            'asset_category' => '新車-普通車',
            'useful_life' => 72,
            'depreciation_method' => 'straight_line',
        ]);
    }

    #[Test]
    public function 減価償却予定は年度ごとの配列として取得できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', '機械装置');
            })
            ->firstOrFail();

        $asset = FixedAsset::create([
            'business_unit_id' => $unit->id,
            'account_id' => $assetSubAccount->account_id,
            'name' => 'サーバー機器',
            'asset_category' => 'machinery',
            'acquisition_date' => '2023-10-01',
            'taxable_amount' => 480000,
            'tax_amount' => 0,
            'useful_life' => 48,
            'depreciation_method' => 'straight_line',
        ]);

        $schedule = app(DepreciationService::class)->calculateDepreciationScheduleUntilFullyDepreciated(
            $asset,
        );

        $this->assertSame([
            2023 => [
                'months' => 3,
                'opening_balance' => 480000,
                'ordinary_amount' => 30000,
                'special_amount' => 0,
                'total_amount' => 30000,
                'ending_balance' => 450000,
            ],
            2024 => [
                'months' => 12,
                'opening_balance' => 450000,
                'ordinary_amount' => 120000,
                'special_amount' => 0,
                'total_amount' => 120000,
                'ending_balance' => 330000,
            ],
            2025 => [
                'months' => 12,
                'opening_balance' => 330000,
                'ordinary_amount' => 120000,
                'special_amount' => 0,
                'total_amount' => 120000,
                'ending_balance' => 210000,
            ],
            2026 => [
                'months' => 12,
                'opening_balance' => 210000,
                'ordinary_amount' => 120000,
                'special_amount' => 0,
                'total_amount' => 120000,
                'ending_balance' => 90000,
            ],
            2027 => [
                'months' => 9,
                'opening_balance' => 90000,
                'ordinary_amount' => 90000,
                'special_amount' => 0,
                'total_amount' => 90000,
                'ending_balance' => 0,
            ],
        ], $schedule);

        $this->assertArrayHasKey(2023, $schedule);
        $this->assertArrayHasKey(2024, $schedule);
        $this->assertArrayHasKey(2025, $schedule);
        $this->assertArrayHasKey(2026, $schedule);
        $this->assertArrayHasKey(2027, $schedule);
    }

    #[Test]
    public function is_fully_depreciatedは年度内に償却が発生しない場合だけtrueになる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);

        $fiscalYear2030 = $unit->createFiscalYear(2030, $user);
        $fiscalYear2031 = $unit->createFiscalYear(2031, $user);
        $fiscalYear2032 = $unit->createFiscalYear(2032, $user);

        $assetAccount = $unit->getAccountByName('車両運搬具');
        $this->assertNotNull($assetAccount);

        $ongoingAsset = FixedAsset::create([
            'business_unit_id' => $unit->id,
            'account_id' => $assetAccount->id,
            'name' => '償却継続中の車両',
            'asset_category' => '新車-普通車',
            'acquisition_date' => '2026-03-01',
            'taxable_amount' => 1_000_000,
            'tax_amount' => 100_000,
            'useful_life' => 72,
            'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
            'is_disposed' => false,
        ]);

        $completedAsset = FixedAsset::create([
            'business_unit_id' => $unit->id,
            'account_id' => $assetAccount->id,
            'name' => '償却完了の車両',
            'asset_category' => '新車-普通車',
            'acquisition_date' => '2024-03-01',
            'taxable_amount' => 1_000_000,
            'tax_amount' => 100_000,
            'useful_life' => 72,
            'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
            'is_disposed' => false,
        ]);

        $service = app(DepreciationService::class);

        // 2031と2032がスケジュールに含まれていることを確認
        $onGoingSchedule = $service->calculateDepreciationScheduleUntilFullyDepreciated($ongoingAsset);
        $this->assertArrayHasKey(2031, $onGoingSchedule);
        $this->assertArrayHasKey(2032, $onGoingSchedule);
        $this->assertFalse($service->isFullyDepreciated($ongoingAsset, $fiscalYear2031));
        $this->assertFalse($service->isFullyDepreciated($ongoingAsset, $fiscalYear2032));

        $completedSchedule = $service->calculateDepreciationScheduleUntilFullyDepreciated($completedAsset);
        // 2030がスケジュールに含まれていることを確認
        $this->assertArrayHasKey(2030, $completedSchedule);
        // 2031がスケジュールに含まれていないことを確認
        $this->assertArrayNotHasKey(2031, $completedSchedule);

        $this->assertTrue($service->isStillDepreciating($completedAsset, $fiscalYear2030));
        $this->assertFalse($service->isFullyDepreciated($completedAsset, $fiscalYear2030));
        $this->assertTrue($service->isFullyDepreciated($completedAsset, $fiscalYear2031));
        $this->assertFalse($service->isStillDepreciating($completedAsset, $fiscalYear2031));
    }

    #[Test]
    public function 軽自動車カテゴリで登録すると耐用年数48ヶ月で償却予定が作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query) {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => 'N-BOX',
                'acquisition_date' => '2025-10-03',
                'taxable_amount' => 12_000_000,
                'tax_amount' => 0,
            ],
            [
                'date' => '2025-10-03',
                'description' => 'N-BOXを購入',
            ],
            actor: $user,
        );

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $fixedAsset->id,
            'asset_category' => '新車-軽自動車',
            'useful_life' => 48,
            'depreciation_method' => 'straight_line',
        ]);
    }

    #[Test]
    #[DataProvider('usedVehicleUsefulLifeCases')]
    public function 中古車カテゴリで登録すると簡便法で耐用年数が設定される(
        string $registrationMethod,
        string $assetCategory,
        string $firstRegistrationDate,
        int $expectedUsefulLifeMonths,
    ): void {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query): void {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->{$registrationMethod}(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '中古車',
                'first_registration_date' => $firstRegistrationDate,
                'acquisition_date' => '2025-10-03',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            [
                'date' => '2025-10-03',
                'description' => '中古車を購入',
            ],
            actor: $user,
        );

        $this->assertDatabaseHas('fixed_assets', [
            'id' => $fixedAsset->id,
            'asset_category' => $assetCategory,
            'useful_life' => $expectedUsefulLifeMonths,
            'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
        ]);
        $this->assertSame($firstRegistrationDate, $fixedAsset->first_registration_date->toDateString());
    }

    #[Test]
    public function 中古車の初度登録日が取得日より後なら登録しない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query): void {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('中古車の first_registration_date は acquisition_date 以前の日付を指定してください。');

        app(DepreciationService::class)->registerUsedStandardCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '未来登録の中古車',
                'first_registration_date' => '2025-10-04',
                'acquisition_date' => '2025-10-03',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            [
                'date' => '2025-10-03',
                'description' => '未来登録の中古車を購入',
            ],
            actor: $user,
        );
    }

    #[Test]
    public function 中古車の初度登録日がなければ登録しない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query): void {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('中古車の登録には first_registration_date が必要です。');

        app(DepreciationService::class)->registerUsedLightCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '初度登録日なしの中古車',
                'acquisition_date' => '2025-10-03',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            [
                'date' => '2025-10-03',
                'description' => '初度登録日なしの中古車を購入',
            ],
            actor: $user,
        );
    }

    #[Test]
    public function 耐用年数を経過した中古車は24ヶ月で償却予定が作成される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', function ($query): void {
                $query->where('name', 'その他の預金');
            })
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerUsedLightCar(
            $fiscalYear,
            $paymentSubAccount,
            [
                'name' => '10年落ちの軽自動車',
                'first_registration_date' => '2015-10-03',
                'acquisition_date' => '2025-10-03',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            [
                'date' => '2025-10-03',
                'description' => '10年落ちの軽自動車を購入',
            ],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        $this->assertSame(24, $fixedAsset->useful_life);
        $this->assertSame(3, $entry->months);
        $this->assertSame(150_000, $entry->ordinary_amount);
        $this->assertSame(150_000, $entry->total_amount);
        $this->assertSame(150_000, $entry->deductible_amount);
    }

    public static function usedVehicleUsefulLifeCases(): array
    {
        return [
            '普通車_経過なし' => [
                'registerUsedStandardCar',
                FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
                '2025-10-03',
                72,
            ],
            '普通車_2年落ち' => [
                'registerUsedStandardCar',
                FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
                '2023-10-03',
                48,
            ],
            '普通車_3年落ち' => [
                'registerUsedStandardCar',
                FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
                '2022-10-03',
                36,
            ],
            '普通車_1年6ヶ月落ち' => [
                'registerUsedStandardCar',
                FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
                '2024-04-03',
                48,
            ],
            '普通車_2年未満の端数月は切り捨て' => [
                'registerUsedStandardCar',
                FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
                '2023-10-20',
                48,
            ],
            '普通車_10年落ち' => [
                'registerUsedStandardCar',
                FixedAsset::ASSET_CATEGORY_USED_STANDARD_CAR,
                '2015-10-03',
                24,
            ],
            '軽自動車_1年落ち' => [
                'registerUsedLightCar',
                FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR,
                '2024-10-03',
                36,
            ],
            '軽自動車_2年落ち' => [
                'registerUsedLightCar',
                FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR,
                '2023-10-03',
                24,
            ],
            '軽自動車_10年落ち' => [
                'registerUsedLightCar',
                FixedAsset::ASSET_CATEGORY_USED_LIGHT_CAR,
                '2015-10-03',
                24,
            ],
        ];
    }

    #[Test]
    public function 過去年度取得の中古車を登録年度で登録すると簡便法耐用年数で当年度分の_entryだけ作成される()
    {
        // 2022年初度登録の中古普通車を2025年に50万円で購入し、
        // 2025年度は Soler 管理外（別処理）で、2026年度から Soler で記帳するケース。
        // 取得仕訳は当年度外なので作られず、簡便法耐用年数(36ヶ月)で2026年度分だけ作成される。
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);

        // 2025年度は DB に作成しない（別処理を想定）
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerUsedStandardCar(
            $fiscalYear2026,
            $paymentSubAccount,
            [
                'name' => '中古の営業車',
                'first_registration_date' => '2022-06-15',
                'acquisition_date' => '2025-06-15',
                'taxable_amount' => 500_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-06-15', 'description' => '中古の営業車を購入（過去年度）'],
            true,
            actor: $user,
        );

        // 簡便法: 経過36ヶ月 → (72 - 36 + 36 * 0.2) / 12 = 3.6 → 3年 = 36ヶ月
        $this->assertSame(36, $fixedAsset->useful_life);

        // 取得日(2025)が登録年度(2026)外なので取得仕訳は作られない
        $this->assertSame(0, $fixedAsset->businessUnit->fiscalYears()
            ->where('year', 2026)
            ->first()
            ->transactions()
            ->count());

        // 2025年度は DB に存在しないため、当年度(2026)分の Entry のみ
        $this->assertSame(1, DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->count());

        // 償却率 = ceil((12 / 36) * 1000) / 1000 = 0.334
        // 年額 = round(500_000 * 0.334) = 167_000、2026年は12ヶ月
        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2026->id,
            'months' => 12,
            'ordinary_amount' => 167_000,
            'total_amount' => 167_000,
            'deductible_amount' => 167_000,
        ]);
    }

    #[Test]
    public function 取得年度と登録年度が同じ場合は_entry1件だけ作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2023,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'ノートPC',
                'asset_category' => 'furniture_fixtures',
                'acquisition_date' => '2023-04-01',
                'taxable_amount' => 120000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 36,
            ],
            ['date' => '2023-04-01', 'description' => 'ノートPC購入'],
            actor: $user,
        );

        $this->assertSame(1, DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->count());

        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2023->id,
            'months' => 9, // 4月〜12月
        ]);
    }

    #[Test]
    public function 過去年度に取得した固定資産を登録すると取得年度から登録年度まで全年度の_entryが作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);

        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);
        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        // 耐用年数60ヶ月 → 月額 = floor(600_000 / 60) = 10_000円
        // 2023年10月取得の資産を2025年度で登録
        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'サーバー機器',
                'asset_category' => 'machinery',
                'acquisition_date' => '2023-10-01',
                'taxable_amount' => 600_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => 'サーバー機器購入（過去年度）'],
            true,
            actor: $user,
        );

        $this->assertSame(3, DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->count());

        // 2023年: 10月〜12月 = 3ヶ月
        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2023->id,
            'months' => 3,
            'ordinary_amount' => 30_000,
            'total_amount' => 30_000,
            'deductible_amount' => 30_000,
        ]);

        // 2024年: 1月〜12月 = 12ヶ月
        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2024->id,
            'months' => 12,
            'ordinary_amount' => 120_000,
            'total_amount' => 120_000,
            'deductible_amount' => 120_000,
        ]);

        // 2025年: 1月〜12月 = 12ヶ月
        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2025->id,
            'months' => 12,
            'ordinary_amount' => 120_000,
            'total_amount' => 120_000,
            'deductible_amount' => 120_000,
        ]);
    }

    #[Test]
    public function d_bに存在しない中間年度は_entryをスキップする()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);

        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);
        // 2024年度はDBに作成しない
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'コピー機',
                'asset_category' => 'machinery',
                'acquisition_date' => '2023-01-01',
                'taxable_amount' => 360_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => 'コピー機購入（過去年度）'],
            true,
            actor: $user,
        );

        // 2024年度が存在しないので2件だけ
        $this->assertSame(2, DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->count());

        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2023->id,
        ]);
        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2025->id,
        ]);
    }

    #[Test]
    public function 事業使用割合が設定された場合は必要経費算入額が按分される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        // 耐用年数48ヶ月 → 月額 = floor(1_200_000 / 48) = 25_000円
        // 事業使用割合80%、2024年1月取得
        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '自家用兼事業用PC',
                'asset_category' => 'furniture_fixtures',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 48,
                'business_usage_ratio' => 0.80,
            ],
            ['date' => '2025-01-01', 'description' => '自家用兼事業用PC購入'],
            true,
            actor: $user,
        );

        // 2024年: 12ヶ月 × 25_000 = 300_000 → 80% = 240_000
        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2024->id,
            'months' => 12,
            'ordinary_amount' => 300_000,
            'total_amount' => 300_000,
            'business_usage_ratio' => '0.80',
            'deductible_amount' => 240_000,
        ]);

        // 2025年: 12ヶ月 × 25_000 = 300_000 → 80% = 240_000
        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2025->id,
            'months' => 12,
            'ordinary_amount' => 300_000,
            'business_usage_ratio' => '0.80',
            'deductible_amount' => 240_000,
        ]);
    }

    #[Test]
    public function 年度末月に取得した場合は1ヶ月分の_entryが作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '年末購入機器',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-12-15',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 60,
            ],
            ['date' => '2025-12-15', 'description' => '年末購入機器'],
            actor: $user,
        );

        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2025->id,
            'months' => 1,
        ]);
    }

    #[Test]
    public function 年度初日に取得した場合は12ヶ月分の_entryが作成される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '年初購入機器',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '年初購入機器'],
            actor: $user,
        );

        $this->assertDatabaseHas('depreciation_entries', [
            'fixed_asset_id' => $fixedAsset->id,
            'fiscal_year_id' => $fiscalYear2025->id,
            'months' => 12,
        ]);
    }

    #[Test]
    public function 年度途中取得の償却スケジュールは月数を整数で計算する()
    {
        $fixedAsset = FixedAsset::factory()->create([
            'acquisition_date' => '2025-03-15',
            'taxable_amount' => 600_000,
            'tax_amount' => 0,
            'useful_life' => 60,
            'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
        ]);

        $schedule = app(DepreciationService::class)
            ->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset);

        $this->assertSame([2025, 2026, 2027, 2028, 2029, 2030], array_keys($schedule));
        $this->assertSame(10, $schedule[2025]['months']);
        $this->assertSame(100_000, $schedule[2025]['ordinary_amount']);
        $this->assertSame(12, $schedule[2026]['months']);
        $this->assertSame(120_000, $schedule[2026]['ordinary_amount']);
        $this->assertSame(2, $schedule[2030]['months']);
        $this->assertSame(20_000, $schedule[2030]['ordinary_amount']);
        $this->assertSame(0, $schedule[2030]['ending_balance']);
    }

    #[Test]
    public function ignore_factualを指定するとfactualentryを無視して純粋計算のスケジュールを返す(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $unit->createFiscalYear(2027, $user);
        $unit->createFiscalYear(2028, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'ignore_factualテスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2025-01-01', 'description' => 'ignore_factualテスト資産の取得'],
            actor: $user,
        );

        $service = app(DepreciationService::class);
        $service->prepareEntriesFor($fiscalYear2026, $user);

        $entry2026 = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2026->id)
            ->firstOrFail();

        $service->adjustEntry($entry2026, ['ordinary_amount' => 240_000], $user);

        $actual = $service->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset->fresh());
        $pure = $service->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset->fresh(), ignoreFactual: true);

        $this->assertSame(240_000, $actual[2026]['total_amount']);
        $this->assertSame(120_000, $pure[2026]['total_amount']);
        $this->assertSame(240_000, $pure[2026]['ending_balance']);
        $this->assertSame(0, $actual[2027]['ending_balance']);
        $this->assertArrayNotHasKey(2028, $actual);
        $this->assertArrayHasKey(2028, $pure);
    }

    #[Test]
    public function 手動調整済みentryは翌年度以降のスケジュール計算に連鎖する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $fiscalYear2027 = $unit->createFiscalYear(2027, $user);
        $unit->createFiscalYear(2028, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '手動調整テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2025-01-01', 'description' => '手動調整テスト資産の取得'],
            actor: $user,
        );

        $service = app(DepreciationService::class);
        $service->prepareEntriesFor($fiscalYear2026, $user);

        $entry2026 = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2026->id)
            ->firstOrFail();

        $service->adjustEntry($entry2026, ['ordinary_amount' => 120_001], $user);

        $schedule = $service->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset->fresh());

        $this->assertSame(239_999, $schedule[2026]['ending_balance']);
        $this->assertSame(239_999, $service->calculateOpeningBalanceFor($fixedAsset->fresh(), $fiscalYear2027));
        $this->assertSame(119_999, $schedule[2027]['ending_balance']);
        $this->assertSame(0, $schedule[2028]['ending_balance']);
    }

    #[Test]
    public function 手動調整済みentryはprepare_entries_forで上書きされない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '上書き防止テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2025-01-01', 'description' => '上書き防止テスト資産の取得'],
            actor: $user,
        );

        $service = app(DepreciationService::class);
        $service->prepareEntriesFor($fiscalYear2026, $user);

        $entry2026 = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2026->id)
            ->firstOrFail();

        $service->adjustEntry($entry2026, ['ordinary_amount' => 100_000], $user);
        $service->prepareEntriesFor($fiscalYear2026, $user);

        $entry2026->refresh();

        $this->assertSame(100_000, (int) $entry2026->total_amount);
        $this->assertTrue((bool) $entry2026->is_manually_adjusted);
    }

    #[Test]
    public function adjust_entryは記帳済みentryを再記帳する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '記帳済み再記帳テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '記帳済み再記帳テスト資産の取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();
        app(DepreciationService::class)->postWithRatio($entry, 1.0, $user);

        $originalTransactionId = (int) $entry->fresh()->transaction_id;

        $adjusted = app(DepreciationService::class)->adjustEntry(
            $entry->fresh(),
            ['ordinary_amount' => 10_000, 'special_amount' => 0],
            $user,
        );

        $this->assertNotNull($adjusted->transaction_id);
        $this->assertNotSame($originalTransactionId, (int) $adjusted->transaction_id);

        $oldTx = Transaction::findOrFail($originalTransactionId);
        $this->assertFalse((bool) $oldTx->is_active);
        $this->assertNotNull($oldTx->deactivated_at);
        $this->assertStringContainsString('再記帳', (string) $oldTx->deactivation_reason);

        $newTx = Transaction::findOrFail((int) $adjusted->transaction_id);
        $this->assertTrue((bool) $newTx->is_active);
        $this->assertSame($originalTransactionId, (int) $newTx->revised_from_transaction_id);
        $this->assertTrue((bool) $newTx->is_adjusting_entry);
        $this->assertSame(
            Transaction::ADJUSTING_ENTRY_TYPE_DEPRECIATION,
            $newTx->adjusting_entry_type,
        );

        $this->assertSame(10_000, (int) $adjusted->total_amount);
        $this->assertTrue((bool) $adjusted->is_manually_adjusted);

        $newDebitTotal = (int) $newTx->journalEntries()
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->sum('net_amount');
        $newCreditTotal = (int) $newTx->journalEntries()
            ->where('type', JournalEntry::TYPE_CREDIT)
            ->sum('net_amount');
        $this->assertSame(10_000, $newDebitTotal);
        $this->assertSame(10_000, $newCreditTotal);
    }

    #[Test]
    public function adjust_entryは事業使用割合0でも再記帳できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'ratio0再記帳テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => 'ratio0再記帳テスト資産の取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();
        app(DepreciationService::class)->postWithRatio($entry, 1.0, $user);

        $adjusted = app(DepreciationService::class)->adjustEntry(
            $entry->fresh(),
            ['ordinary_amount' => 10_000, 'special_amount' => 0, 'business_usage_ratio' => 0.0],
            $user,
        );

        $this->assertSame(0, (int) $adjusted->deductible_amount);
        $this->assertNotNull($adjusted->transaction_id);

        $newTx = Transaction::findOrFail((int) $adjusted->transaction_id);
        $this->assertTrue((bool) $newTx->is_active);

        $ownerDrawSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '事業主貸'))
            ->firstOrFail();
        $expenseSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('name', '減価償却費'))
            ->firstOrFail();

        $this->assertSame(
            0,
            $newTx->journalEntries()->where('sub_account_id', $expenseSubAccount->id)->count(),
            '経費 debit 行は net_amount 0 になるので生成されない',
        );
        $this->assertSame(
            10_000,
            (int) $newTx->journalEntries()
                ->where('sub_account_id', $ownerDrawSubAccount->id)
                ->where('type', JournalEntry::TYPE_DEBIT)
                ->sum('net_amount'),
        );
    }

    #[Test]
    public function adjust_entryは決算済み年度のentryを拒否する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '決算済み調整拒否テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '決算済み調整拒否テスト資産の取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();
        $fiscalYear2025->forceFill(['is_closed' => true])->save();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('決算済みの年度');

        app(DepreciationService::class)->adjustEntry($entry->fresh(), ['ordinary_amount' => 10_000], $user);
    }

    #[Test]
    public function depreciation_entryモデルから手動調整できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'モデルAPIテスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => 'モデルAPIテスト資産の取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        $adjusted = $entry->adjust([
            'ordinary_amount' => 10_001,
        ], $user);

        $this->assertSame(10_001, (int) $adjusted->total_amount);
        $this->assertTrue((bool) $adjusted->is_manually_adjusted);
    }

    #[Test]
    public function adjust_entryは他事業体の明細を調整できない(): void
    {
        $owner = User::factory()->create();
        $ownerUnit = $owner->createBusinessUnitWithDefaults(['name' => '所有者事業体']);
        $fiscalYear = $ownerUnit->createFiscalYear(2025, $owner);

        $assetSubAccount = $ownerUnit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $ownerUnit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '認可テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '認可テスト資産の取得'],
            actor: $owner,
        );

        $attacker = User::factory()->create();
        $attacker->createBusinessUnitWithDefaults(['name' => '攻撃者事業体']);

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        $this->expectException(AuthorizationException::class);

        app(DepreciationService::class)->adjustEntry($entry, ['total_amount' => 10_000], $attacker);
    }

    #[Test]
    public function factual_entryがあっても月数は計算値を使ってスケジュールを継続する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $unit->createFiscalYear(2027, $user);
        $unit->createFiscalYear(2028, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '月数保護テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-10-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2025-10-01', 'description' => '月数保護テスト資産の取得'],
            actor: $user,
        );

        $entry2025 = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        $entry2025->forceFill([
            'months' => 1,
            'total_amount' => 30_001,
            'ordinary_amount' => 30_001,
            'is_manually_adjusted' => true,
        ])->save();

        $schedule = app(DepreciationService::class)->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset->fresh());

        $this->assertSame(3, $schedule[2025]['months']);
        $this->assertSame(12, $schedule[2026]['months']);
        $this->assertSame(12, $schedule[2027]['months']);
        $this->assertSame(12, $schedule[2028]['months']);
        $this->assertSame(9, $schedule[2029]['months']);
    }

    #[Test]
    public function adjust_entryでspecial_amountを設定できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '割増償却テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '割増償却テスト資産の取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        $adjusted = app(DepreciationService::class)->adjustEntry($entry, [
            'ordinary_amount' => 240_000,
            'special_amount' => 60_000,
        ], $user);

        $this->assertSame(240_000, (int) $adjusted->ordinary_amount);
        $this->assertSame(60_000, (int) $adjusted->special_amount);
        $this->assertSame(300_000, (int) $adjusted->total_amount);
        $this->assertSame(300_000, (int) $adjusted->deductible_amount);
        $this->assertTrue((bool) $adjusted->is_manually_adjusted);
    }

    #[Test]
    public function adjust_entryで設定したspecial_amountは翌年度以降のスケジュールに反映される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $unit->createFiscalYear(2027, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        // 480_000 / 48ヶ月 = 月10_000。年額120_000。
        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '割増償却の連鎖テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2025-01-01', 'description' => '割増償却の連鎖テスト資産の取得'],
            actor: $user,
        );

        $service = app(DepreciationService::class);

        $entry2025 = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        // 2025年に普通120_000 + 割増60_000 = 合計180_000を設定
        $service->adjustEntry($entry2025, [
            'ordinary_amount' => 120_000,
            'special_amount' => 60_000,
        ], $user);

        $schedule = $service->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset->fresh());

        // 2025年末の未償却残高は 480_000 - 180_000 = 300_000
        $this->assertSame(180_000, $schedule[2025]['total_amount']);
        $this->assertSame(60_000, $schedule[2025]['special_amount']);
        $this->assertSame(300_000, $schedule[2025]['ending_balance']);
        $this->assertSame(300_000, $service->calculateOpeningBalanceFor($fixedAsset->fresh(), $fiscalYear2026));

        // 2026年度以降も未償却残高が正しく連鎖する
        $this->assertSame(180_000, $schedule[2026]['ending_balance']);
        $this->assertSame(60_000, $schedule[2027]['ending_balance']);
    }

    #[Test]
    public function adjust_entryでopening_balanceを上書きすると翌年度以降のスケジュールに連鎖する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $unit->createFiscalYear(2027, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        // 過年度 (2024) 取得。480_000 / 48ヶ月 = 月10_000 → 年120_000
        // 2024 は 12ヶ月、ordinary = 120_000、ending = 360_000
        // → 2025 の reference opening = 360_000
        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '期首上書きテスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2024-01-01', 'description' => '期首上書きテスト資産の取得'],
            true,
            actor: $user,
        );

        $service = app(DepreciationService::class);

        $entry2025 = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        // 2025年の期首金額を 360_000 → 400_000 に上書き。ordinary は 100_000 に。
        $adjusted = $service->adjustEntry($entry2025, [
            'opening_balance' => 400_000,
            'ordinary_amount' => 100_000,
        ], $user);

        $this->assertSame(400_000, (int) $adjusted->opening_balance_override);

        $schedule = $service->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset->fresh());

        // 2025年: opening = 400_000, total = 100_000, ending = 300_000
        $this->assertSame(400_000, $schedule[2025]['opening_balance']);
        $this->assertSame(300_000, $schedule[2025]['ending_balance']);

        // 翌年度 (2026) の期首は前年末残高 300_000 を継承
        $this->assertSame(300_000, $service->calculateOpeningBalanceFor($fixedAsset->fresh(), $fiscalYear2026));
        $this->assertSame(300_000, $schedule[2026]['opening_balance']);
    }

    #[Test]
    public function adjust_entryで入力したopening_balanceがreference値と等しければoverrideはクリアされる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        // 過年度 (2024) 取得。2025 の reference opening = 360_000 (上のテストと同じ)
        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => 'override クリアテスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2024-01-01', 'description' => 'override クリアテスト資産の取得'],
            true,
            actor: $user,
        );

        $service = app(DepreciationService::class);

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        // 一度上書きしてから
        $service->adjustEntry($entry, [
            'opening_balance' => 400_000,
            'ordinary_amount' => 100_000,
        ], $user);

        $this->assertSame(400_000, (int) $entry->fresh()->opening_balance_override);

        // reference値 (schedule 計算値 360_000) と等しい値を入れて上書きを解除
        $service->adjustEntry($entry->fresh(), [
            'opening_balance' => 360_000,
            'ordinary_amount' => 100_000,
        ], $user);

        $this->assertNull($entry->fresh()->opening_balance_override);
    }

    #[Test]
    public function adjust_entryは当年度取得のentryでopening_balanceの上書きを拒否する_p3(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->getSubAccountByName('機械装置', '機械装置');
        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        // 当年度 (2025) 取得
        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '当年度取得の期首上書き拒否テスト',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2025-01-01', 'description' => '当年度取得資産'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('当年度取得の固定資産の期首金額は上書きできません。');

        app(DepreciationService::class)->adjustEntry(
            $entry,
            ['opening_balance' => 400_000, 'ordinary_amount' => 100_000],
            $user,
        );
    }

    #[Test]
    public function adjust_entryはopening_txが未登録なら期首仕訳を触らない_p1_s1(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        // 過年度 (2024) 取得。opening tx はまだ未登録 (registerInitialOpeningTransfer を呼ばない)
        $asset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'S1テスト軽自動車',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'S1テスト軽自動車'],
            true,
            actor: $user,
        );

        $entry2025 = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        $this->assertNull($entry2025->opening_transaction_id, 'opening_transaction_id は null');

        $beforeOpeningCount = $fiscalYear2025->transactions()->where('is_opening_entry', true)->count();

        // opening_balance を上書き
        app(DepreciationService::class)->adjustEntry(
            $entry2025,
            ['opening_balance' => 500_000, 'ordinary_amount' => 100_000],
            $user,
        );

        // 期首仕訳は一切作られない
        $afterOpeningCount = $fiscalYear2025->transactions()->where('is_opening_entry', true)->count();
        $this->assertSame($beforeOpeningCount, $afterOpeningCount);
        $this->assertSame(0, $afterOpeningCount);

        // entry の override は保存される
        $this->assertSame(500_000, (int) $entry2025->fresh()->opening_balance_override);
    }

    #[Test]
    public function adjust_entryはopening_txが登録済かつactiveなら期首仕訳をreviseする_p2_s2(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $asset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'S2テスト軽自動車',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'S2テスト軽自動車'],
            true,
            actor: $user,
        );

        // 期首振替を登録 → opening tx がアクティブに存在
        $initialTx = app(DepreciationService::class)->registerInitialOpeningTransfer(
            $asset,
            $fiscalYear2025,
            $user,
        );

        $entry2025 = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        $this->assertSame($initialTx->id, (int) $entry2025->opening_transaction_id);
        $this->assertTrue($initialTx->fresh()->is_active);

        // opening_balance を上書き → 期首仕訳が revise される
        app(DepreciationService::class)->adjustEntry(
            $entry2025,
            ['opening_balance' => 500_000, 'ordinary_amount' => 100_000],
            $user,
        );

        // 元 tx は deactivated
        $this->assertFalse($initialTx->fresh()->is_active);

        // active な fixed_asset opening tx は 1 本のまま、debit は override 値
        $activeTx = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->firstOrFail();
        $this->assertNotSame($initialTx->id, $activeTx->id);

        $activeTx->load('journalEntries.subAccount.account');
        $debit = $activeTx->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $credit = $activeTx->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame(500_000, (int) $debit->net_amount);
        $this->assertSame(500_000, (int) $credit->net_amount);
        $this->assertSame('車両運搬具', $debit->subAccount->account->name);
        $this->assertSame('元入金', $credit->subAccount->account->name);
    }

    #[Test]
    public function adjust_entryはopening_txがdeactivatedでもactive_revisionがあればreviseする_p2_s3(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $service = app(DepreciationService::class);

        // 資産A を登録 → T1 作成、entryA.opening_transaction_id = T1
        $assetA = $service->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'S3-A',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'S3-A取得'],
            true,
            actor: $user,
        );
        $t1 = $service->registerInitialOpeningTransfer($assetA, $fiscalYear2025, $user);

        // 資産B を登録 → T1 を revise して T2 作成、entryB.opening_transaction_id = T2
        // この時 T1 は deactivated だが T2 が active revision として存在
        $assetB = $service->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'S3-B',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 800_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'S3-B取得'],
            true,
            actor: $user,
        );
        $t2 = $service->registerInitialOpeningTransfer($assetB, $fiscalYear2025, $user);

        $this->assertFalse($t1->fresh()->is_active);
        $this->assertTrue($t2->fresh()->is_active);

        $entryA = DepreciationEntry::query()
            ->where('fixed_asset_id', $assetA->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        // entryA.opening_transaction_id は T1 (deactivated) を指したまま
        $this->assertSame($t1->id, (int) $entryA->opening_transaction_id);

        // entryA の opening_balance を上書き → T2 (active revision) を再度 revise
        $service->adjustEntry(
            $entryA,
            ['opening_balance' => 1_000_000, 'ordinary_amount' => 100_000],
            $user,
        );

        // T2 が deactivated、新 T3 が active
        $this->assertFalse($t2->fresh()->is_active);

        $activeTx = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->firstOrFail();
        $this->assertNotSame($t1->id, $activeTx->id);
        $this->assertNotSame($t2->id, $activeTx->id);

        // 新 tx には A の新 opening (1_000_000) と B の opening (残存簿価) の 2 本の debit
        $activeTx->load('journalEntries.subAccount.account');
        $debits = $activeTx->journalEntries->where('type', JournalEntry::TYPE_DEBIT)->values();
        $this->assertCount(2, $debits);

        $totalDebit = (int) $debits->sum('net_amount');
        $credit = $activeTx->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame($totalDebit, (int) $credit->net_amount);
    }

    #[Test]
    public function adjust_entryはopening_txがdeactivatedで_active_revisionが無ければ期首仕訳を触らない_p1_s4(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $service = app(DepreciationService::class);

        $asset = $service->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'S4テスト',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'S4テスト取得'],
            true,
            actor: $user,
        );

        $t1 = $service->registerInitialOpeningTransfer($asset, $fiscalYear2025, $user);

        // T1 を revision chain 外で deactivate (取消系相当)
        $t1->forceFill(['is_active' => false])->save();

        $activeCountBefore = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->count();
        $this->assertSame(0, $activeCountBefore, 'active な fixed_asset opening tx は無い');

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        // opening_balance を上書き → active な opening tx が無いので revise しない
        $service->adjustEntry(
            $entry,
            ['opening_balance' => 500_000, 'ordinary_amount' => 100_000],
            $user,
        );

        // active な opening tx は依然として無い (新規作成もされない)
        $activeCountAfter = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->count();
        $this->assertSame(0, $activeCountAfter);

        // entry の override は保存される
        $this->assertSame(500_000, (int) $entry->fresh()->opening_balance_override);
    }

    #[Test]
    public function adjust_entryはordinary_amountなどopening_balance以外の修正では期首仕訳を触らない_a1(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $service = app(DepreciationService::class);

        $asset = $service->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'A1テスト軽自動車',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'A1テスト取得'],
            true,
            actor: $user,
        );

        $initialTx = $service->registerInitialOpeningTransfer($asset, $fiscalYear2025, $user);
        $initialDebitAmount = (int) $initialTx->journalEntries
            ->firstWhere('type', JournalEntry::TYPE_DEBIT)->net_amount;

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        // ordinary_amount と business_usage_ratio のみ修正 (opening_balance は触らない)
        $service->adjustEntry(
            $entry,
            ['ordinary_amount' => 200_000, 'business_usage_ratio' => 0.8],
            $user,
        );

        // 元 opening tx は active のまま (revise されない)
        $this->assertTrue($initialTx->fresh()->is_active);

        // active な fixed_asset opening tx は元と同じ、debit も変わらない
        $activeTx = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->firstOrFail();
        $this->assertSame($initialTx->id, $activeTx->id);

        $activeTx->load('journalEntries');
        $debit = $activeTx->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $this->assertSame($initialDebitAmount, (int) $debit->net_amount);
    }

    #[Test]
    public function adjust_entryは一般opening経由のentryを固定資産opening_revise時に混ぜない(): void
    {
        // 回帰: prepareEntriesFor が「任意の active opening entry」を FK にセットするため、
        // 一般 opening しか存在しない年度で rollover 経由の資産の entry には一般 opening の
        // tx id が入る。その後で別の年度 (or 別の資産経由) で fixed_asset opening を
        // 作った場合、sync 対象を fixed_asset opening の revision chain に絞らないと
        // 一般 opening 経由の entry まで rebuild に巻き込んでしまう。
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $service = app(DepreciationService::class);

        // 資産 X (rollover 経由の想定): entry を作った後、opening_transaction_id に
        // 手動で「一般 opening」の tx id を入れる (prepareEntriesFor が rollover 後にする挙動を再現)
        $assetX = $service->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'X (rollover 経由想定)',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'X 取得'],
            true,
            actor: $user,
        );

        // 一般 opening を作成 (現金 500_000 / 元入金 500_000)
        $fiscalYear2025->registerOpeningEntry(
            [['account_name' => '現金', 'sub_account_name' => '現金', 'amount' => 500_000]],
            $user,
        );
        $generalOpening = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_GENERAL)
            ->where('is_active', true)
            ->firstOrFail();

        $entryX = DepreciationEntry::query()
            ->where('fixed_asset_id', $assetX->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();
        $entryX->forceFill(['opening_transaction_id' => $generalOpening->id])->save();

        // 資産 Y を通常フローで期首振替登録 (fixed_asset opening を新規作成)
        $assetY = $service->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'Y (通常登録)',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 800_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'Y 取得'],
            true,
            actor: $user,
        );
        $fixedAssetOpening = $service->registerInitialOpeningTransfer($assetY, $fiscalYear2025, $user);

        // fixed_asset opening の初期 debit は Y の期首簿価のみ (X は含まれない想定)
        $fixedAssetOpening->load('journalEntries');
        $initialDebitCount = $fixedAssetOpening->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)->count();
        $this->assertSame(1, $initialDebitCount, '初期は Y の 1 行のみ');

        // Y の entry の opening_balance を override → sync が発火
        $entryY = DepreciationEntry::query()
            ->where('fixed_asset_id', $assetY->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        $service->adjustEntry(
            $entryY,
            ['opening_balance' => 700_000, 'ordinary_amount' => 100_000],
            $user,
        );

        // revise 後、active な fixed_asset opening は Y のみを含む (X は混ざらない)
        $activeTx = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->firstOrFail();

        $activeTx->load('journalEntries.subAccount.account');
        $debits = $activeTx->journalEntries->where('type', JournalEntry::TYPE_DEBIT)->values();

        $this->assertCount(1, $debits, 'X (一般 opening 経由) は含まれない');
        $this->assertSame(700_000, (int) $debits->first()->net_amount);

        // 一般 opening は無傷 (revise されない)
        $this->assertTrue($generalOpening->fresh()->is_active);
    }

    #[Test]
    public function adjust_entryは参加資産のopeningが全て0なら固定資産openingをdeactivateする(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $service = app(DepreciationService::class);

        $asset = $service->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => '全額償却テスト',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => '全額償却テスト取得'],
            true,
            actor: $user,
        );

        $initialTx = $service->registerInitialOpeningTransfer($asset, $fiscalYear2025, $user);
        $this->assertTrue($initialTx->fresh()->is_active);

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        // 唯一の参加資産の opening_balance を 0 に上書き
        // → 新 debit 合計が 0 → revise で空 rows になり Validator 例外にならず、deactivate されること
        $service->adjustEntry(
            $entry,
            ['opening_balance' => 0, 'ordinary_amount' => 0],
            $user,
        );

        // 元 tx はまだ deactivated 状態
        $this->assertFalse($initialTx->fresh()->is_active);

        // active な fixed_asset opening tx は無い (revise では無く deactivate)
        $activeCount = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->count();
        $this->assertSame(0, $activeCount);

        // 新規 revision の Transaction が作られていないことも確認 (deactivate は revise ではない)
        $totalFixedAssetOpeningCount = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->count();
        $this->assertSame(1, $totalFixedAssetOpeningCount, 'revise ではなく deactivate なので tx 数は変わらない');
    }

    #[Test]
    public function adjust_entryは決算済み年度の明細を拒否する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '決算済み年度テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '決算済み年度テスト資産の取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        $fiscalYear2025->forceFill(['is_closed' => true])->save();

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('決算済みの年度の減価償却明細は調整できません。');

        app(DepreciationService::class)->adjustEntry($entry->fresh(), ['ordinary_amount' => 10_000], $user);
    }

    #[Test]
    public function create_depreciation_entries_up_toはfactual_entryを上書きしない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '再生成保護テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 480_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 48,
            ],
            ['date' => '2025-01-01', 'description' => '再生成保護テスト資産の取得'],
            actor: $user,
        );

        app(DepreciationService::class)->prepareEntriesFor($fiscalYear2026, $user);

        $entry2026 = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2026->id)
            ->firstOrFail();

        $entry2026->forceFill([
            'ordinary_amount' => 100_000,
            'total_amount' => 100_000,
            'deductible_amount' => 100_000,
            'is_manually_adjusted' => true,
        ])->save();

        $method = new \ReflectionMethod(DepreciationService::class, 'createDepreciationEntriesUpTo');
        $method->setAccessible(true);
        $method->invoke(
            app(DepreciationService::class),
            $fiscalYear2026,
            $fixedAsset->fresh(),
            '2025-01-01',
            ['business_usage_ratio' => 1.0],
        );

        $entry2026->refresh();

        $this->assertSame(100_000, (int) $entry2026->total_amount);
        $this->assertTrue((bool) $entry2026->is_manually_adjusted);
    }

    #[Test]
    public function 取得日が月初でも月末でも初年度の月数は取得月から年末までの月数になる()
    {
        $expectedMonthsByAcquisitionDate = [
            '2025-01-01' => 12,
            '2025-03-01' => 10,
            '2025-03-31' => 10,
            '2025-12-31' => 1,
        ];

        foreach ($expectedMonthsByAcquisitionDate as $acquisitionDate => $expectedMonths) {
            $fixedAsset = FixedAsset::factory()->create([
                'acquisition_date' => $acquisitionDate,
                'taxable_amount' => 600_000,
                'tax_amount' => 0,
                'useful_life' => 60,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
            ]);

            $schedule = app(DepreciationService::class)
                ->calculateDepreciationScheduleUntilFullyDepreciated($fixedAsset);

            $this->assertSame(
                $expectedMonths,
                $schedule[2025]['months'],
                "acquisition_date: {$acquisitionDate}",
            );
        }
    }

    #[Test]
    public function register_transaction_forは未記帳entryから減価償却仕訳を作成する()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();
        $expenseSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '減価償却費'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '工作機械',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '工作機械購入'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        app(DepreciationService::class)->registerTransactionFor($entry, $user);

        $entry->refresh();

        $this->assertNotNull($entry->transaction_id);
        $this->assertFalse($entry->isUnposted());

        $transaction = Transaction::findOrFail($entry->transaction_id);

        $this->assertSame($fiscalYear2025->id, $transaction->fiscal_year_id);
        $this->assertSame('2025-12-31', $transaction->date->toDateString());
        $this->assertSame('2025年 減価償却: 工作機械', $transaction->description);
        $this->assertTrue($transaction->is_adjusting_entry);
        $this->assertSame(Transaction::ADJUSTING_ENTRY_TYPE_DEPRECIATION, $transaction->adjusting_entry_type);
        $this->assertCount(2, $transaction->journalEntries);

        $this->assertTrue(
            $transaction->journalEntries->contains(
                fn (JournalEntry $journalEntry) => $journalEntry->type === JournalEntry::TYPE_DEBIT
                    && $journalEntry->sub_account_id === $expenseSubAccount->id
                    && $journalEntry->net_amount === $entry->deductible_amount
                    && $journalEntry->tax_type === JournalEntry::TAX_TYPE_OUT_OF_SCOPE
            )
        );

        $this->assertTrue(
            $transaction->journalEntries->contains(
                fn (JournalEntry $journalEntry) => $journalEntry->type === JournalEntry::TYPE_CREDIT
                    && $journalEntry->sub_account_id === $assetSubAccount->id
                    && $journalEntry->net_amount === $entry->deductible_amount
                    && $journalEntry->tax_type === JournalEntry::TAX_TYPE_OUT_OF_SCOPE
            )
        );
    }

    #[Test]
    public function register_transaction_forは事業使用割合が100未満のとき家事按分分を事業主貸に振る(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '家事按分テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();
        $expenseSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '減価償却費'))
            ->firstOrFail();
        $ownerDrawSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '事業主貸'))
            ->firstOrFail();

        // 1_200_000 / 48ヶ月 = 月25_000。2025年一杯で total = 300_000。
        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '家事按分対象機',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 48,
            ],
            ['date' => '2025-01-01', 'description' => '家事按分対象機購入'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();

        // 事業使用割合80%で記帳
        // → 減価償却費 240_000 / 事業主貸 60_000 / 機械装置 300_000
        app(DepreciationService::class)->postWithRatio($entry, 0.80, $user);

        $transaction = Transaction::findOrFail($entry->fresh()->transaction_id);
        $this->assertCount(3, $transaction->journalEntries);

        $this->assertTrue(
            $transaction->journalEntries->contains(
                fn (JournalEntry $je) => $je->type === JournalEntry::TYPE_DEBIT
                    && $je->sub_account_id === $expenseSubAccount->id
                    && $je->net_amount === 240_000
            ),
            '減価償却費の借方が deductible_amount で計上されている',
        );

        $this->assertTrue(
            $transaction->journalEntries->contains(
                fn (JournalEntry $je) => $je->type === JournalEntry::TYPE_DEBIT
                    && $je->sub_account_id === $ownerDrawSubAccount->id
                    && $je->net_amount === 60_000
            ),
            '事業主貸の借方が家事按分分 (total - deductible) で計上されている',
        );

        $this->assertTrue(
            $transaction->journalEntries->contains(
                fn (JournalEntry $je) => $je->type === JournalEntry::TYPE_CREDIT
                    && $je->sub_account_id === $assetSubAccount->id
                    && $je->net_amount === 300_000
            ),
            '固定資産の貸方が total_amount で計上されている',
        );
    }

    #[Test]
    public function register_transaction_forは他ユーザーのentryを記帳できない()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '認可テスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '認可テスト資産購入'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();
        $otherUser = User::factory()->create();

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この減価償却明細を記帳する権限がありません。');

        app(DepreciationService::class)->registerTransactionFor($entry, $otherUser);
    }

    #[Test]
    public function register_transaction_forは記帳済みentryを再記帳できない()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $assetSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear2025,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '検査装置',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => 'straight_line',
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '検査装置購入'],
            actor: $user,
        );

        $entry = DepreciationEntry::where('fixed_asset_id', $fixedAsset->id)->firstOrFail();
        $service = app(DepreciationService::class);

        $service->registerTransactionFor($entry, $user);

        $this->expectException(\InvalidArgumentException::class);

        $service->registerTransactionFor($entry->fresh(), $user);
    }

    #[Test]
    public function register_initial_opening_transferは_過年度取得の資産に期首振替仕訳を作成する_2022取得2023登録()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        // schedule: 2022 は 2ヶ月, ordinary = 6313499 * 0.167 * 2/12 = 175726 (round half up)
        // 2022 ending_balance = 6313499 - 175726 = 6137773
        $expectedOpeningBalance = 6_137_773;

        $transaction = app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $user,
        );

        $this->assertNotNull($transaction);
        $this->assertSame($fiscalYear2023->id, $transaction->fiscal_year_id);
        $this->assertTrue($transaction->is_opening_entry);
        $this->assertSame(Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET, $transaction->opening_entry_type);
        $this->assertFalse((bool) $transaction->is_adjusting_entry);
        $this->assertSame('2023-01-01', $transaction->date->toDateString());
        $this->assertSame('固定資産の期首残高設定', $transaction->description);

        $this->assertCount(2, $transaction->journalEntries);

        $debit = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $credit = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame($expectedOpeningBalance, (int) $debit->net_amount);
        $this->assertSame($expectedOpeningBalance, (int) $credit->net_amount);
        $this->assertSame('車両運搬具', $debit->subAccount->account->name);
        $this->assertSame('元入金', $credit->subAccount->account->name);

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2023->id)
            ->firstOrFail();
        $this->assertSame($transaction->id, (int) $entry->opening_transaction_id);
    }

    #[Test]
    public function register_initial_opening_transferは当年entryのopening_balance_overrideを反映する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        // 過年度 (2024) 取得の軽自動車を 2025 に登録
        $asset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2025,
            $paymentSubAccount,
            [
                'name' => 'override反映テスト軽自動車',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => 'override反映テスト軽自動車の取得'],
            true,
            actor: $user,
        );

        $service = app(DepreciationService::class);

        // 期首振替を実行する「前」に、2025 の entry の期首金額を 500_000 に上書き
        $entry2025 = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();

        $service->adjustEntry($entry2025, [
            'opening_balance' => 500_000,
            'ordinary_amount' => 100_000,
        ], $user);

        // その後で期首振替を実行 → override 値で作られること
        $transaction = $service->registerInitialOpeningTransfer(
            $asset->fresh(),
            $fiscalYear2025,
            $user,
        );

        $debit = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $credit = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame(500_000, (int) $debit->net_amount);
        $this->assertSame(500_000, (int) $credit->net_amount);
        $this->assertSame('車両運搬具', $debit->subAccount->account->name);
        $this->assertSame('元入金', $credit->subAccount->account->name);
    }

    #[Test]
    public function register_initial_opening_transferは途中の_fiscal_yearが存在しなくても正しい期首簿価で作成する_2020取得2023登録()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => '2020取得N-BOX',
                'acquisition_date' => '2020-04-15',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => '2020-04-15', 'description' => '2020取得N-BOX取得'],
            true,
            actor: $user,
        );

        // 軽自動車: 耐用年数 48ヶ月, 償却率 = ceil(12/48*1000)/1000 = 0.250
        // 年額 = 1_320_000 * 0.250 = 330_000
        // 2020: 9ヶ月 (4月〜12月) → 330_000 * 9/12 = 247_500, ending = 1_072_500
        // 2021: 12ヶ月 → 330_000, ending = 742_500
        // 2022: 12ヶ月 → 330_000, ending = 412_500
        $expectedOpeningBalance = 412_500;

        $transaction = app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $user,
        );

        $debit = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $credit = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame($expectedOpeningBalance, (int) $debit->net_amount);
        $this->assertSame($expectedOpeningBalance, (int) $credit->net_amount);
        $this->assertSame('車両運搬具', $debit->subAccount->account->name);
        $this->assertSame('元入金', $credit->subAccount->account->name);

        // 途中年度 (2020,2021,2022) の FiscalYear が DB に無いことも改めて確認
        $this->assertFalse($unit->fiscalYears()->where('year', 2020)->exists());
        $this->assertFalse($unit->fiscalYears()->where('year', 2021)->exists());
        $this->assertFalse($unit->fiscalYears()->where('year', 2022)->exists());
    }

    #[Test]
    public function register_initial_opening_transferは取得日が当年度内なら例外()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => '当年取得車',
                'acquisition_date' => '2023-05-01',
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            ['date' => '2023-05-01', 'description' => '当年取得車購入'],
            actor: $user,
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('過年度取得の固定資産にのみ期首振替を作成できます。');

        app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $user,
        );
    }

    #[Test]
    public function register_initial_opening_transferは二重登録を例外で拒否する()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        $service = app(DepreciationService::class);
        $service->registerInitialOpeningTransfer($fixedAsset, $fiscalYear2023, $user);

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('この固定資産の期首振替は既に登録されています。');

        $service->registerInitialOpeningTransfer($fixedAsset->fresh(), $fiscalYear2023, $user);
    }

    #[Test]
    public function register_initial_opening_transferは他ユーザーからの呼び出しを拒否する()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        $otherUser = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $otherUser,
        );
    }

    #[Test]
    public function register_initial_opening_transferはactorがnullなら_authorization_exception()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        $this->expectException(AuthorizationException::class);

        app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            null,
        );
    }

    #[Test]
    public function register_initial_opening_transferは期首簿価0の完全償却済み資産で例外()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        // 軽自動車 (48ヶ月) を 2018-01-01 に取得 → 2021 末で償却終了。
        // 2022 は schedule に存在せず、期首簿価は 0 になる。
        $fixedAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => '古い軽',
                'acquisition_date' => '2018-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2018-01-01', 'description' => '古い軽取得'],
            true,
            actor: $user,
        );

        $this->assertSame(
            0,
            app(DepreciationService::class)->calculateOpeningBalanceFor($fixedAsset, $fiscalYear2023),
        );

        $this->expectException(\InvalidArgumentException::class);
        $this->expectExceptionMessage('期首簿価が 0 以下のため期首振替は作成できません。');

        app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $user,
        );
    }

    #[Test]
    public function active_initial_opening_transactionはrevision_chainを辿って現行の_activeを返す()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $service = app(DepreciationService::class);

        // 1件目登録 → 新規 opening entry (T1)
        $assetA = $service->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        $t1 = $service->registerInitialOpeningTransfer($assetA, $fiscalYear2023, $user);

        // 2件目登録 → 既存 opening entry を revise (T2)
        $assetB = $service->registerNewLightCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'N-BOX',
                'acquisition_date' => '2022-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => '2022-01-01', 'description' => 'N-BOX取得'],
            true,
            actor: $user,
        );

        $t2 = $service->registerInitialOpeningTransfer($assetB, $fiscalYear2023, $user);

        $this->assertNotSame($t1->id, $t2->id);

        // T1 は deactivated、revision は T2
        $this->assertFalse($t1->fresh()->is_active);
        $this->assertTrue($t2->fresh()->is_active);

        // 1件目資産の DepreciationEntry の FK は T1 を指したまま
        $entryA = DepreciationEntry::query()
            ->where('fixed_asset_id', $assetA->id)
            ->where('fiscal_year_id', $fiscalYear2023->id)
            ->firstOrFail();
        $this->assertSame($t1->id, (int) $entryA->opening_transaction_id);

        // active accessor は revision chain を辿って T2 を返す
        $active = $entryA->activeOpeningTransaction();
        $this->assertNotNull($active);
        $this->assertSame($t2->id, $active->id);
        $this->assertTrue($active->is_active);

        // 2件目資産の DepreciationEntry の FK 自体が T2
        $entryB = DepreciationEntry::query()
            ->where('fixed_asset_id', $assetB->id)
            ->where('fiscal_year_id', $fiscalYear2023->id)
            ->firstOrFail();
        $this->assertSame($t2->id, (int) $entryB->opening_transaction_id);
    }

    #[Test]
    public function 期首振替_transactionを削除すると_depreciation_entryの_fkが_nullにされる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        $transaction = app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $fixedAsset->id)
            ->where('fiscal_year_id', $fiscalYear2023->id)
            ->firstOrFail();

        $this->assertSame($transaction->id, (int) $entry->opening_transaction_id);

        $transaction->delete();

        $this->assertNull($entry->fresh()->opening_transaction_id);

        // FK がクリアされたので、再度期首振替を作成できる
        $newTransaction = app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset->fresh(),
            $fiscalYear2023,
            $user,
        );
        $this->assertNotSame($transaction->id, $newTransaction->id);
    }

    #[Test]
    public function register_initial_opening_transferは既存opening_entryが無ければ新規作成()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $this->assertSame(
            0,
            $fiscalYear2023->transactions()->where('is_opening_entry', true)->count(),
        );

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        $transaction = app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $user,
        );

        // fixed_asset タイプの期首仕訳が 1 本存在する
        $this->assertSame(
            1,
            $fiscalYear2023->transactions()
                ->where('is_opening_entry', true)
                ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
                ->where('is_active', true)
                ->count(),
        );
        $this->assertSame(Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET, $transaction->opening_entry_type);
        $this->assertSame('固定資産の期首残高設定', $transaction->description);
    }

    #[Test]
    public function register_initial_opening_transferは既存のgeneral期首仕訳を触らず_固定資産専用の期首仕訳を独立して作成する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        // 既存の general opening entry を「現金 1_000_000 / 元入金 1_000_000」で用意
        $fiscalYear2023->registerOpeningEntry(
            [
                ['account_name' => '現金', 'sub_account_name' => '現金', 'amount' => 1_000_000],
            ],
            $user,
        );

        $generalOpeningEntry = $fiscalYear2023->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_GENERAL)
            ->firstOrFail();
        $generalId = $generalOpeningEntry->id;

        $fixedAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );

        $expectedOpeningBalance = 6_137_773;

        $fixedAssetOpening = app(DepreciationService::class)->registerInitialOpeningTransfer(
            $fixedAsset,
            $fiscalYear2023,
            $user,
        );

        // 別 transaction として作成される
        $this->assertNotSame($generalId, $fixedAssetOpening->id);
        $this->assertSame(Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET, $fixedAssetOpening->opening_entry_type);

        // general opening entry は無傷 (revise されていない)
        $generalOpeningEntry->refresh();
        $this->assertTrue($generalOpeningEntry->is_active);

        $generalOpeningEntry->load('journalEntries.subAccount.account');
        $this->assertCount(2, $generalOpeningEntry->journalEntries);
        $generalDebit = $generalOpeningEntry->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $generalCredit = $generalOpeningEntry->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame('現金', $generalDebit->subAccount->account->name);
        $this->assertSame(1_000_000, (int) $generalDebit->net_amount);
        $this->assertSame('元入金', $generalCredit->subAccount->account->name);
        $this->assertSame(1_000_000, (int) $generalCredit->net_amount);

        // fixed_asset opening entry は 車両運搬具 debit + 元入金 credit
        $fixedAssetOpening->load('journalEntries.subAccount.account');
        $this->assertCount(2, $fixedAssetOpening->journalEntries);
        $faDebit = $fixedAssetOpening->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $faCredit = $fixedAssetOpening->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame('車両運搬具', $faDebit->subAccount->account->name);
        $this->assertSame($expectedOpeningBalance, (int) $faDebit->net_amount);
        $this->assertSame('元入金', $faCredit->subAccount->account->name);
        $this->assertSame($expectedOpeningBalance, (int) $faCredit->net_amount);

        // 年度全体では general + fixed_asset の 2 本の opening entry が存在
        $this->assertSame(
            2,
            $fiscalYear2023->transactions()->where('is_opening_entry', true)->where('is_active', true)->count(),
        );
    }

    #[Test]
    public function 複数固定資産を登録すると1つのopening_entryに複数debit行が並ぶ_同じ車両運搬具()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $service = app(DepreciationService::class);

        $assetA = $service->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );
        $service->registerInitialOpeningTransfer($assetA, $fiscalYear2023, $user);

        $assetB = $service->registerNewLightCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'N-BOX',
                'acquisition_date' => '2022-01-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => '2022-01-01', 'description' => 'N-BOX取得'],
            true,
            actor: $user,
        );
        $service->registerInitialOpeningTransfer($assetB, $fiscalYear2023, $user);

        // active な opening entry は 1 本
        $this->assertSame(
            1,
            $fiscalYear2023->transactions()->where('is_opening_entry', true)->where('is_active', true)->count(),
        );

        $activeOpening = $fiscalYear2023->transactions()
            ->with('journalEntries.subAccount.account')
            ->where('is_opening_entry', true)
            ->where('is_active', true)
            ->firstOrFail();

        $vehicleDebits = $activeOpening->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->filter(fn ($e) => $e->subAccount->account->name === '車両運搬具')
            ->values();

        $this->assertCount(2, $vehicleDebits);

        // Tesla 期首簿価 = 6_137_773, N-BOX (48ヶ月, 2022年 12ヶ月償却) = 990_000
        // N-BOX: rate = 0.250, annual = 330_000, 2022 ending = 990_000
        $expectedNBoxOpening = 990_000;
        $amounts = $vehicleDebits->map(fn ($e) => (int) $e->net_amount)->sort()->values()->all();
        $this->assertSame([$expectedNBoxOpening, 6_137_773], $amounts);
    }

    #[Test]
    public function 異なるsub_accountの固定資産を登録するとsub_accountごとにdebit行が並ぶ()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $vehicleSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '車両運搬具'))
            ->firstOrFail();
        $machinerySubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', '機械装置'))
            ->firstOrFail();
        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $service = app(DepreciationService::class);

        $car = $service->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => 'Tesla',
                'acquisition_date' => '2022-11-20',
                'taxable_amount' => 5_682_150,
                'tax_amount' => 631_349,
            ],
            ['date' => '2022-11-20', 'description' => 'Tesla取得'],
            true,
            actor: $user,
        );
        $service->registerInitialOpeningTransfer($car, $fiscalYear2023, $user);

        $machine = $service->registerFixedAsset(
            $fiscalYear2023,
            $machinerySubAccount,
            $paymentSubAccount,
            [
                'name' => '旋盤',
                'asset_category' => 'machinery',
                'acquisition_date' => '2022-01-01',
                'taxable_amount' => 500_000,
                'tax_amount' => 0,
                'useful_life' => 120,
                'depreciation_method' => 'straight_line',
            ],
            ['date' => '2022-01-01', 'description' => '旋盤取得'],
            true,
            actor: $user,
        );
        $service->registerInitialOpeningTransfer($machine, $fiscalYear2023, $user);

        $activeOpening = $fiscalYear2023->transactions()
            ->with('journalEntries.subAccount.account')
            ->where('is_opening_entry', true)
            ->where('is_active', true)
            ->firstOrFail();

        $debits = $activeOpening->journalEntries->where('type', JournalEntry::TYPE_DEBIT)->values();
        $accountNames = $debits->map(fn ($e) => $e->subAccount->account->name)->sort()->values()->all();

        $this->assertContains('車両運搬具', $accountNames);
        $this->assertContains('機械装置', $accountNames);
    }

    #[Test]
    public function needs_initial_opening_transferは過年度取得かつ未登録のときのみtrue()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear2023 = $unit->createFiscalYear(2023, $user);

        $paymentSubAccount = $unit->subAccounts()
            ->whereHas('account', fn ($query) => $query->where('name', 'その他の預金'))
            ->firstOrFail();

        $currentYearAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => '当年取得車',
                'acquisition_date' => '2023-05-01',
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            ['date' => '2023-05-01', 'description' => '当年取得車購入'],
            actor: $user,
        );

        $pastAsset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear2023,
            $paymentSubAccount,
            [
                'name' => '過年取得車',
                'acquisition_date' => '2022-05-01',
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            ['date' => '2022-05-01', 'description' => '過年取得車取得'],
            true,
            actor: $user,
        );

        $this->assertFalse($currentYearAsset->needsInitialOpeningTransfer($fiscalYear2023));
        $this->assertTrue($pastAsset->needsInitialOpeningTransfer($fiscalYear2023));

        app(DepreciationService::class)->registerInitialOpeningTransfer(
            $pastAsset,
            $fiscalYear2023,
            $user,
        );

        $this->assertFalse($pastAsset->fresh()->needsInitialOpeningTransfer($fiscalYear2023));
    }

    #[Test]
    #[Group('mysql')]
    public function rollover時は翌年度以降取得の固定資産を期首仕訳に含めない(): void
    {
        // 回帰: 未来取得の資産 (締めた年度末の帳簿にまだ載っていないもの) が
        // rollover の fixed_asset 期首仕訳に混入し、BS を過大計上してしまう。
        // 該当資産は取得年度の通常フローで扱う想定。
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '未来取得FA事業体']);

        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $service = app(DepreciationService::class);

        // 2024 に取得日 2025-06-01 の固定資産を先行登録 (取得仕訳は入らない)。
        $service->registerNewLightCar(
            $fiscalYear2024,
            $paymentSubAccount,
            [
                'name' => '来年納車の軽自動車',
                'acquisition_date' => '2025-06-01',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-06-01', 'description' => '来年納車軽自動車'],
            true,
            actor: $user,
        );

        // 2024 の帳簿は空 (取得仕訳は取得年度でないと入らないため)。close して rollover。
        $fiscalYear2024->close($user);

        $rolloverData = $fiscalYear2024->calculateRolloverData();
        $this->assertSame([], $rolloverData['fixed_asset_opening_entries'], '未来取得の資産は含まれない');

        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        try {
            app(FiscalYearRollover::class)->rollover($fiscalYear2024, $fiscalYear2025, $user);
        } catch (\DomainException $e) {
            // 帳簿が空なら「繰越する残高がありません」で終わる - 期待挙動。
            $this->assertSame('繰越する残高がありません。', $e->getMessage());
        }

        $fixedAssetOpening = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->first();

        $this->assertNull($fixedAssetOpening, '未来取得の資産で fixed_asset 期首仕訳が作られてはいけない');
    }

    #[Test]
    #[Group('mysql')]
    public function rollover後の期首金額override_が固定資産期首仕訳に反映される(): void
    {
        // 回帰: rollover が general 期首仕訳しか作らないと、次年度で
        // opening_balance_override を変えても journal は書き変わらない。
        // rollover は general と fixed_asset の 2 本を作り、adjustEntry の
        // sync が fixed_asset 側だけを revise するのが期待する挙動。
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '繰越FA事業体']);

        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $service = app(DepreciationService::class);

        // 2024 年に車を取得 → 取得仕訳が入るので closed year 末で車両運搬具に残高が残る。
        $car = $service->registerNewLightCar(
            $fiscalYear2024,
            $paymentSubAccount,
            [
                'name' => '軽自動車',
                'acquisition_date' => '2024-01-10',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-10', 'description' => '軽自動車取得'],
            true,
            actor: $user,
        );

        // 2024 年の減価償却を確定させて close する。
        $service->prepareEntriesFor($fiscalYear2024, $user);
        foreach ($car->depreciationEntries()->get() as $entry) {
            $service->registerTransactionFor($entry, $user);
        }
        $fiscalYear2024->close($user);

        // 2025 年を作って rollover。
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        app(FiscalYearRollover::class)->rollover($fiscalYear2024, $fiscalYear2025, $user);

        // general と fixed_asset の 2 本が active であるべき。
        $generalOpening = $fiscalYear2025->transactions()
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_GENERAL)
            ->where('is_active', true)
            ->first();
        $fixedAssetOpening = $fiscalYear2025->transactions()
            ->with('journalEntries.subAccount.account')
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->first();

        $this->assertNotNull($fixedAssetOpening, 'rollover 後に fixed_asset 期首仕訳が存在するはず');
        // 車両運搬具 debit 行は fixed_asset 側にあり、general 側にはない。
        if ($generalOpening !== null) {
            $generalOpening->load('journalEntries.subAccount.account');
            $generalHasCarDebit = $generalOpening->journalEntries
                ->where('type', JournalEntry::TYPE_DEBIT)
                ->contains(fn ($e) => $e->subAccount->account->name === '車両運搬具');
            $this->assertFalse($generalHasCarDebit, '車両運搬具 debit は general 側に含まれない');
        }

        $initialFaDebit = (int) $fixedAssetOpening->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)->sum('net_amount');
        $this->assertGreaterThan(0, $initialFaDebit, 'fixed_asset 期首仕訳に車の debit があるはず');

        // prepareEntriesFor が entry を作り、fixed_asset opening tx に紐付ける。
        $service->prepareEntriesFor($fiscalYear2025, $user);
        $entry2025 = DepreciationEntry::query()
            ->where('fixed_asset_id', $car->id)
            ->where('fiscal_year_id', $fiscalYear2025->id)
            ->firstOrFail();
        $this->assertSame(
            $fixedAssetOpening->id,
            (int) $entry2025->opening_transaction_id,
            'entry の opening_transaction_id は fixed_asset opening を指す',
        );

        // マスターで期首金額を override → sync が fixed_asset 期首仕訳を revise。
        $overrideAmount = 300_000;
        $service->adjustEntry(
            $entry2025,
            ['opening_balance' => $overrideAmount, 'ordinary_amount' => 100_000],
            $user,
        );

        $activeFaOpening = $fiscalYear2025->transactions()
            ->with('journalEntries')
            ->where('is_opening_entry', true)
            ->where('opening_entry_type', Transaction::OPENING_ENTRY_TYPE_FIXED_ASSET)
            ->where('is_active', true)
            ->firstOrFail();

        $revisedFaDebit = (int) $activeFaOpening->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)->sum('net_amount');
        $this->assertSame($overrideAmount, $revisedFaDebit, 'override 額が fixed_asset 期首仕訳に反映される');
    }

    // 後回し
    //     #[Test]
    //     public function 固定資産を登録すると取得仕訳も同時に登録される_課税事業者_税別仕訳()
    //     {
    //         $user = User::factory()->create();
    //         $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
    //         $fiscalYear = $unit->createFiscalYear(2023, $user);

    //         // 課税事業者
    //         $fiscalYear->update(['is_taxable' => true]);

    //         // 税別仕訳
    //         $fiscalYear->update(['is_tax_exclusive' => true]);

    //         $assetAccount = $unit->accounts()->where('name', '機械装置')->first();
    //         $paymentAccount = $unit->accounts()->where('name', 'その他の預金')->first();

    //         // 仮払消費税アカウントを追加（明示）
    //         $taxAccount = $unit->accounts()->create([
    //             'name' => '仮払消費税',
    //             'type' => 'asset',
    //         ]);

    //         $fixedAssetData = [
    //             'name' => 'ノートPC',
    //             'asset_category' => 'furniture_fixtures',
    //             'acquisition_date' => '2023-06-01',
    //             'taxable_amount' => 150000,
    //             'tax_type' => 'taxable_purchases_10',
    //             'tax_amount' => 15000,
    //             'depreciation_method' => 'straight_line',
    //             'useful_life' => 36,
    //         ];

    //         $transactionData = [
    //             'date' => '2023-06-01',
    //             'description' => 'ノートPCを購入',
    //         ];

    //         $fixedAsset = app(DepreciationService::class)->registerFixedAsset(
    //             $fiscalYear,
    //             $assetAccount,
    //             $paymentAccount,
    //             $fixedAssetData,
    //             $transactionData,
    //         );

    //         $this->assertDatabaseHas('fixed_assets', [
    //             'name' => 'ノートPC',
    //             'business_unit_id' => $unit->id,
    //             'taxable_amount' => 150000,
    //             'tax_amount' => 15000,
    //         ]);

    //         $transaction = Transaction::where('description', 'ノートPCを購入')->first();
    //         $this->assertCount(3, $transaction->journalEntries);

    //         $this->assertTrue(
    //             $transaction->journalEntries->contains(
    //                 fn($e) =>
    //                 $e->type === 'debit' &&
    //                     $e->account_id === $assetAccount->id &&
    //                     $e->net_amount === 150000
    //             )
    //         );

    //         $this->assertTrue(
    //             $transaction->journalEntries->contains(
    //                 fn($e) =>
    //                 $e->type === 'debit' &&
    //                     $e->account->name === '仮払消費税' &&
    //                     $e->net_amount === 15000
    //             )
    //         );

    //         $this->assertTrue(
    //             $transaction->journalEntries->contains(
    //                 fn($e) =>
    //                 $e->type === 'credit' &&
    //                     $e->account_id === $paymentAccount->id &&
    //                     $e->net_amount === 165000
    //             )
    //         );
    //     }
    //
}
