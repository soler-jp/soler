<?php

namespace Tests\Feature\Livewire\Pages;

use App\Livewire\Pages\FixedAssetsIndex;
use App\Models\DepreciationEntry;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\DepreciationService;
use App\Setup\Initializers\GeneralBusinessInitializer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FixedAssetsIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function initializeUnit(User $user, int $year = 2025)
    {
        return (new GeneralBusinessInitializer)->initialize($user, [
            'name' => 'テスト事業体',
            'type' => 'general',
            'year' => $year,
            'is_taxable' => false,
            'is_tax_exclusive' => false,
            'cash_balance' => null,
            'bank_accounts' => [],
            'fixed_assets' => [],
            'recurring_templates' => [],
        ]);
    }

    #[Test]
    public function 固定資産ページが表示される(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user);

        $this->actingAs($user);

        $this->get(route('fixed-assets.index'))
            ->assertOk()
            ->assertSeeLivewire(FixedAssetsIndex::class);
    }

    #[Test]
    public function ダッシュボードには固定資産パネルが表示されない(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user);

        $this->actingAs($user);

        $this->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeLivewire(FixedAssetsIndex::class);
    }

    #[Test]
    public function 登録済みの固定資産が一覧に表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '一覧確認用資産',
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
        ]);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertSee('一覧確認用資産');
    }

    #[Test]
    public function 複数カテゴリがあると接続型タブパネルで一覧を表示する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '車両資産',
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
            'account_id' => $unit->getAccountByName('車両運搬具')->id,
        ]);
        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '備品資産',
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR,
            'account_id' => $unit->getAccountByName('工具器具備品')->id,
        ]);

        $html = Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertSee(__('fixed_assets.panel.tabs.all'))
            ->assertSee('車両運搬具')
            ->assertSee('工具器具備品')
            ->html();

        $this->assertStringContainsString('ui-tab-panel ui-tab-panel--connected-rounded ui-tab-panel--size-default ui-tab-panel--shape-default overflow-x-auto', $html);
    }

    #[Test]
    public function 単一カテゴリのときは全てタブを表示せずそのカテゴリを初期選択する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '車両資産',
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
            'account_id' => $unit->getAccountByName('車両運搬具')->id,
        ]);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertSet('active_category', '車両運搬具')
            ->assertDontSee(__('fixed_assets.panel.tabs.all'))
            ->assertSee('車両運搬具')
            ->assertSee('車両資産');
    }

    #[Test]
    public function カテゴリタブを切り替えると対象カテゴリの固定資産だけ表示する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '車両資産',
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
            'account_id' => $unit->getAccountByName('車両運搬具')->id,
        ]);
        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '建物資産',
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR,
            'account_id' => $unit->getAccountByName('建物附属設備')->id,
        ]);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertSet('active_category', FixedAssetsIndex::CATEGORY_ALL)
            ->assertSee('車両資産')
            ->assertSee('建物資産')
            ->call('setActiveCategory', '車両運搬具')
            ->assertSet('active_category', '車両運搬具')
            ->assertSee('車両資産')
            ->assertDontSee('建物資産')
            ->call('setActiveCategory', '建物附属設備')
            ->assertSet('active_category', '建物附属設備')
            ->assertSee('建物資産')
            ->assertDontSee('車両資産');
    }

    #[Test]
    public function 編集可能な資産の行に編集ボタンが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '編集可能な資産',
            'acquisition_transaction_id' => null,
        ]);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertSee(__('fixed_assets.list.actions.edit'))
            ->assertSeeHtml('wire:click="startEditAsset(');
    }

    #[Test]
    public function 手動調整済み資産の行には編集ボタンが表示されない(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $asset = $service->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '手動調整済みの資産',
                'acquisition_date' => $fiscalYear->start_date->toDateString(),
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            ['date' => $fiscalYear->start_date->toDateString(), 'description' => '取得仕訳'],
            actor: $user,
        );

        $entry = $asset->depreciationEntries()
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();
        $service->adjustEntry($entry, ['ordinary_amount' => 100_000], $user);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertDontSeeHtml('wire:click="startEditAsset(');
    }

    #[Test]
    public function start_edit_assetでediting_asset_idがセットされる(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        $asset = FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'acquisition_transaction_id' => null,
        ]);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startEditAsset', $asset->id)
            ->assertSet('editing_asset_id', $asset->id)
            ->call('cancelEditAsset')
            ->assertSet('editing_asset_id', null);
    }

    #[Test]
    public function 編集不可の資産にはstart_edit_assetが効かない(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $asset = $service->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '編集不可',
                'acquisition_date' => $fiscalYear->start_date->toDateString(),
                'taxable_amount' => 3_000_000,
                'tax_amount' => 300_000,
            ],
            ['date' => $fiscalYear->start_date->toDateString(), 'description' => '取得仕訳'],
            actor: $user,
        );

        $entry = $asset->depreciationEntries()
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();
        $service->adjustEntry($entry, ['ordinary_amount' => 100_000], $user);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startEditAsset', $asset->id)
            ->assertSet('editing_asset_id', null);
    }

    #[Test]
    public function fixed_asset_updatedイベントでediting_asset_idがクリアされ一覧が更新される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        $asset = FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '編集前の名前',
            'acquisition_transaction_id' => null,
        ]);

        $component = Livewire::actingAs($user)->test(FixedAssetsIndex::class)
            ->call('startEditAsset', $asset->id)
            ->assertSet('editing_asset_id', $asset->id)
            ->assertSee('編集前の名前');

        $asset->update(['name' => '編集後の名前']);

        $component->dispatch('fixed-asset-updated')
            ->assertSet('editing_asset_id', null)
            ->assertSee('編集後の名前')
            ->assertDontSee('編集前の名前');
    }

    #[Test]
    public function fixed_asset_createdイベントを受けて一覧が更新される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        $component = Livewire::actingAs($user)->test(FixedAssetsIndex::class);
        $component->assertDontSee('後から追加された資産');

        FixedAsset::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '後から追加された資産',
            'asset_category' => FixedAsset::ASSET_CATEGORY_NEW_LIGHT_CAR,
        ]);

        $component->dispatch('fixed-asset-created')
            ->assertSee('後から追加された資産');
    }

    #[Test]
    public function 過年度取得の資産に未計上バッジと計上ボタンが出る(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $pastAsset = $service->registerNewLightCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '過年取得の軽自動車',
                'acquisition_date' => '2023-05-10',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => '2023-05-10', 'description' => '過年取得の軽自動車 を取得'],
            true,
            actor: $user,
        );

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertDontSee(__('fixed_assets.opening_transfer.not_booked_label'))
            ->assertSee(__('fixed_assets.opening_transfer.actions.inline_start'))
            ->assertDontSeeHtml('wire:model.live="businessUsagePercents.'.$pastAsset->id.'"')
            ->assertDontSee(__('fixed_assets.list.depreciation.post_button_fallback'))
            ->assertSeeHtml('wire:click="startOpeningTransferConfirm('.$pastAsset->id.')"');
    }

    #[Test]
    public function 当年度取得の資産には未計上バッジも計上ボタンも出ない(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '当年取得の軽自動車',
                'acquisition_date' => $fiscalYear->start_date->toDateString(),
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => $fiscalYear->start_date->toDateString(), 'description' => '当年取得の軽自動車 を取得'],
            actor: $user,
        );

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertDontSee(__('fixed_assets.opening_transfer.not_booked_label'))
            ->assertDontSee(__('fixed_assets.opening_transfer.actions.inline_start'));
    }

    #[Test]
    public function 期首振替の計上ボタンを押すと確認カードに金額が表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $pastAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '過年取得の軽自動車',
                'acquisition_date' => '2023-05-10',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => '2023-05-10', 'description' => '過年取得の軽自動車 を取得'],
            true,
            actor: $user,
        );

        // 軽自動車 (48ヶ月) 2023-05 取得 → 償却率 0.250, 年額 330_000
        // 2023: 8ヶ月, 220_000, ending = 1_100_000
        // 2024: 12ヶ月, 330_000, ending = 770_000
        // 2025 期首簿価 = 770_000
        $expectedOpeningBalance = 770_000;

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startOpeningTransferConfirm', $pastAsset->id)
            ->assertSet('opening_transfer_asset_id', $pastAsset->id)
            ->assertSee(__('fixed_assets.opening_transfer.confirm_heading'))
            ->assertSee(__('fixed_assets.opening_transfer.confirm_labels.name'))
            ->assertSee(__('fixed_assets.opening_transfer.confirm_labels.acquisition_date'))
            ->assertSee(__('fixed_assets.opening_transfer.confirm_labels.first_registration_date'))
            ->assertSee(__('fixed_assets.opening_transfer.confirm_labels.opening_balance'))
            ->assertSee(__('fixed_assets.opening_transfer.actions.submit'))
            ->assertDontSee(__('fixed_assets.opening_transfer.not_booked_label'))
            ->assertSee(number_format($expectedOpeningBalance));
    }

    #[Test]
    public function 期首振替を確認から送信すると期首仕訳が作成され_f_kが立つ(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $pastAsset = app(DepreciationService::class)->registerNewLightCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '過年取得の軽自動車',
                'acquisition_date' => '2023-05-10',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => '2023-05-10', 'description' => '過年取得の軽自動車 を取得'],
            true,
            actor: $user,
        );

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startOpeningTransferConfirm', $pastAsset->id)
            ->call('submitOpeningTransfer')
            ->assertSet('opening_transfer_asset_id', null)
            ->assertSee(__('fixed_assets.messages.opening_transfer_registered'));

        $this->assertNotNull(
            DepreciationEntry::query()
                ->where('fixed_asset_id', $pastAsset->id)
                ->where('fiscal_year_id', $fiscalYear->id)
                ->value('opening_transaction_id'),
        );

        // opening entry が 1 本作成されている
        $this->assertSame(
            1,
            $fiscalYear->transactions()->where('is_opening_entry', true)->where('is_active', true)->count(),
        );
    }

    #[Test]
    public function 計上済みの資産にはボタンが出ない(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $pastAsset = $service->registerNewLightCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '過年取得の軽自動車',
                'acquisition_date' => '2023-05-10',
                'taxable_amount' => 1_200_000,
                'tax_amount' => 120_000,
            ],
            ['date' => '2023-05-10', 'description' => '過年取得の軽自動車 を取得'],
            true,
            actor: $user,
        );

        $service->registerInitialOpeningTransfer($pastAsset, $fiscalYear, $user);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertDontSee(__('fixed_assets.opening_transfer.not_booked_label'))
            ->assertDontSee(__('fixed_assets.opening_transfer.actions.inline_start'));
    }

    #[Test]
    public function 償却スケジュールのアコーディオンを開閉すると計算列と反映列が表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $asset = $service->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => 'スケジュール表示テスト',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => 'スケジュール表示テスト を取得'],
            actor: $user,
        );

        $component = Livewire::actingAs($user)->test(FixedAssetsIndex::class);

        $component->assertDontSee(__('fixed_assets.list.schedule.columns.calc_amount'));

        $component->call('toggleAssetSchedule', $asset->id)
            ->assertSet('expanded_asset_ids', [$asset->id])
            ->assertSee(__('fixed_assets.list.details.category'))
            ->assertSee(FixedAsset::ASSET_CATEGORY_NEW_STANDARD_CAR)
            ->assertSee(__('fixed_assets.list.details.first_registration_date'))
            ->assertSee(__('fixed_assets.list.details.tax_type'))
            ->assertSee(__('fixed_assets.list.details.description'))
            ->assertSee(__('fixed_assets.list.details.payment_account'))
            ->assertSee('2025-01-01')
            ->assertSee(__('fixed_assets.list.actions.hide_detail'))
            ->assertSee(__('fixed_assets.list.schedule.columns.calc_amount'))
            ->assertSee(__('fixed_assets.list.schedule.columns.opening_balance'))
            ->assertSee(__('fixed_assets.list.schedule.columns.ordinary_amount'))
            ->assertSee(__('fixed_assets.list.schedule.columns.special_amount'))
            ->assertSee(__('fixed_assets.list.schedule.acquisition_row', ['date' => '2025-01-01']))
            ->assertSee(__('fixed_assets.list.schedule.year_with_months', ['year' => 2025, 'months' => 12]))
            ->assertSee(__('fixed_assets.auto_description', ['name' => 'スケジュール表示テスト']))
            ->assertSee('事業主借')
            ->assertSee(__('transactions.journal_form.tax_type_labels.out_of_scope'));

        $component->call('toggleAssetSchedule', $asset->id)
            ->assertSet('expanded_asset_ids', [])
            ->assertDontSee(__('fixed_assets.list.schedule.columns.calc_amount'))
            ->assertSee(__('fixed_assets.list.actions.show_detail'));
    }

    #[Test]
    public function 一覧テーブルに状態名称取得日取得金額今年の償却金額を表示する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;
        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '一覧列確認',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => '一覧列確認 を取得'],
            actor: $user,
        );

        $component = Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertSee(__('fixed_assets.list.columns.status'))
            ->assertSee(__('fixed_assets.list.columns.name'))
            ->assertSee(__('fixed_assets.list.columns.acquisition_date'))
            ->assertSee(__('fixed_assets.list.columns.acquisition_cost'))
            ->assertSee(__('fixed_assets.list.columns.current_year_depreciation_amount'))
            ->assertSee(__('fixed_assets.list.depreciation.columns.percent'))
            ->assertSee(__('fixed_assets.list.depreciation.columns.deductible_preview'))
            ->assertSee('一覧列確認')
            ->assertSee(__('fixed_assets.list.status.in_use'))
            ->assertSee('2025-01-01')
            ->assertSee('720,000 '.__('fixed_assets.units.yen'))
            ->assertSee(__('fixed_assets.list.actions.show_detail'));

        $this->assertSame(120_240, $component->instance()->currentYearDepreciationAmount($unit->fixedAssets()->firstOrFail()));
        $this->assertStringContainsString(
            __('fixed_assets.list.depreciation.post_button', [
                'amount' => $component->instance()->japaneseAmountLabel(120_240),
            ]),
            $component->html()
        );
    }

    #[Test]
    public function 一覧で割合変更に応じた経費計上額プレビューが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;
        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '割合プレビュー確認',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => '割合プレビュー確認 を取得'],
            actor: $user,
        );

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->set("businessUsagePercents.{$asset->id}", 80)
            ->assertSee('96,192 '.__('fixed_assets.units.yen'));
    }

    #[Test]
    public function 一覧で割合を変更して減価償却費を計上できる(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;
        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '一覧計上確認',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => '一覧計上確認 を取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->set("businessUsagePercents.{$asset->id}", 50)
            ->call('postCurrentYearDepreciation', $asset->id)
            ->assertSee(__('fixed_assets.list.depreciation.success', ['name' => '一覧計上確認']));

        $entry->refresh();
        $this->assertSame('0.50', (string) $entry->business_usage_ratio);
        $this->assertSame(60_120, (int) $entry->deductible_amount);
        $this->assertNotNull($entry->transaction_id);
    }

    #[Test]
    public function 複数の資産のスケジュールを同時に展開できる(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $assetA = $service->registerNewStandardCar($fiscalYear, $paymentSub, [
            'name' => '複数展開A',
            'acquisition_date' => '2025-01-01',
            'taxable_amount' => 720_000,
            'tax_amount' => 0,
        ], ['date' => '2025-01-01', 'description' => '複数展開A を取得'],
            actor: $user, );
        $assetB = $service->registerNewStandardCar($fiscalYear, $paymentSub, [
            'name' => '複数展開B',
            'acquisition_date' => '2025-02-01',
            'taxable_amount' => 480_000,
            'tax_amount' => 0,
        ], ['date' => '2025-02-01', 'description' => '複数展開B を取得'],
            actor: $user, );

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('toggleAssetSchedule', $assetA->id)
            ->call('toggleAssetSchedule', $assetB->id)
            ->assertSet('expanded_asset_ids', [$assetA->id, $assetB->id])
            ->call('toggleAssetSchedule', $assetA->id)
            ->assertSet('expanded_asset_ids', [$assetB->id]);
    }

    #[Test]
    public function 手動調整の後は償却スケジュールで計算列と反映列に差が出る(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $asset = $service->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '手動調整表示テスト',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => '手動調整表示テスト を取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        $service->adjustEntry($entry, ['ordinary_amount' => 111_111], $user);

        $rows = Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('toggleAssetSchedule', $asset->id)
            ->instance()
            ->assetSchedule($asset->fresh());

        $this->assertSame(2025, $rows[0]['year']);
        $this->assertSame(120_240, $rows[0]['calc_amount']);
        $this->assertSame(111_111, $rows[0]['actual_amount']);
        $this->assertSame(111_111, $rows[0]['actual_ordinary_amount']);
        $this->assertSame(0, $rows[0]['actual_special_amount']);
        $this->assertNotSame($rows[0]['calc_ending'], $rows[0]['actual_ending']);
    }

    #[Test]
    public function start_edit_entryで編集フォームが開き_submit_edit_entryで割増償却額を保存できる(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => 'inline編集テスト',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => 'inline編集テスト を取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startEditEntry', $entry->id)
            ->assertSet('editing_entry_id', $entry->id)
            ->assertSet('edit_ordinary_amount', (int) $entry->ordinary_amount)
            ->assertSet('edit_special_amount', 0)
            ->assertSet('edit_business_usage_percent', 100)
            ->set('edit_ordinary_amount', 100_000)
            ->set('edit_special_amount', 50_000)
            ->set('edit_business_usage_percent', 80)
            ->call('submitEditEntry')
            ->assertSet('editing_entry_id', null);

        $entry->refresh();
        $this->assertSame(100_000, (int) $entry->ordinary_amount);
        $this->assertSame(50_000, (int) $entry->special_amount);
        $this->assertSame(150_000, (int) $entry->total_amount);
        $this->assertSame(120_000, (int) $entry->deductible_amount);
        $this->assertSame('0.80', (string) $entry->business_usage_ratio);
        $this->assertTrue((bool) $entry->is_manually_adjusted);
    }

    #[Test]
    public function 償却スケジュールを展開したまま編集モードに入っても描画エラーにならない(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => 'スケジュール展開編集テスト',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => 'スケジュール展開編集テスト を取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('toggleAssetSchedule', $asset->id)
            ->call('startEditEntry', $entry->id)
            ->assertSet('editing_entry_id', $entry->id)
            ->assertSee(__('fixed_assets.list.schedule.edit.submit'))
            ->assertSee(__('fixed_assets.list.schedule.edit.cancel'));
    }

    #[Test]
    public function submit_edit_entryで期首金額の上書きも保存できる(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        // 過年度 (2024) 取得 → 2025 の entry で期首上書き可能。
        // 720_000 / 償却率 0.167 (=ceil(12/72*1000)/1000) → 年 120_240
        // 2024: 12ヶ月, ordinary = 120_240, ending = 599_760
        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '期首上書き編集テスト',
                'acquisition_date' => '2024-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2024-01-01', 'description' => '期首上書き編集テスト を取得'],
            true,
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startEditEntry', $entry->id)
            ->assertSet('edit_opening_balance', 599_760)
            ->set('edit_opening_balance', 500_000)
            ->set('edit_ordinary_amount', 100_000)
            ->set('edit_special_amount', 0)
            ->set('edit_business_usage_percent', 100)
            ->call('submitEditEntry')
            ->assertSet('editing_entry_id', null);

        $entry->refresh();
        $this->assertSame(500_000, (int) $entry->opening_balance_override);
        $this->assertSame(100_000, (int) $entry->ordinary_amount);
    }

    #[Test]
    public function start_edit_entryは決算済みの明細を開かない(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;

        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $asset = app(DepreciationService::class)->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '決算済み編集不可テスト',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => '決算済み編集不可テスト を取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        $fiscalYear->forceFill(['is_closed' => true])->save();

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startEditEntry', $entry->id)
            ->assertSet('editing_entry_id', null);
    }

    #[Test]
    public function 記帳済みの資産には修正するボタンが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;
        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $asset = $service->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '記帳済み割合修正テスト',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => '記帳済み割合修正テスト を取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        $service->postWithRatio($entry, 1.0, $user);

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->assertSee(__('fixed_assets.list.depreciation.edit_start'))
            ->assertDontSee(__('fixed_assets.list.depreciation.posted_short'));
    }

    #[Test]
    public function 一覧で記帳済みの割合を修正登録できる(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user, year: 2025);
        $fiscalYear = $unit->currentFiscalYear;
        $paymentSub = $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $service = app(DepreciationService::class);
        $asset = $service->registerNewStandardCar(
            $fiscalYear,
            $paymentSub,
            [
                'name' => '記帳済み割合修正登録テスト',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 720_000,
                'tax_amount' => 0,
            ],
            ['date' => '2025-01-01', 'description' => '記帳済み割合修正登録テスト を取得'],
            actor: $user,
        );

        $entry = DepreciationEntry::query()
            ->where('fixed_asset_id', $asset->id)
            ->where('fiscal_year_id', $fiscalYear->id)
            ->firstOrFail();

        $service->postWithRatio($entry, 1.0, $user);
        $originalTransactionId = (int) $entry->fresh()->transaction_id;

        Livewire::actingAs($user)
            ->test(FixedAssetsIndex::class)
            ->call('startEditPostedCurrentYearDepreciation', $asset->id)
            ->assertSet('editing_posted_ratio_asset_id', $asset->id)
            ->set("businessUsagePercents.{$asset->id}", 80)
            ->call('submitEditPostedCurrentYearDepreciation', $asset->id)
            ->assertSet('editing_posted_ratio_asset_id', null)
            ->assertSee(__('fixed_assets.messages.adjusted'));

        $entry->refresh();
        $this->assertSame('0.80', (string) $entry->business_usage_ratio);
        $this->assertSame(96_192, (int) $entry->deductible_amount);
        $this->assertNotSame($originalTransactionId, (int) $entry->transaction_id);
    }
}
