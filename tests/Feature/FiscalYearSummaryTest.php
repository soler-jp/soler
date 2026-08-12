<?php

namespace Tests\Feature;

use App\Models\User;
use App\Services\TransactionRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FiscalYearSummaryTest extends TestCase
{
    use RefreshDatabase;

    private function subAccountByTypeOrName($unit, string $typeOrName)
    {
        return $unit->subAccounts()
            ->whereHas('account', fn ($q) => $q->where('type', $typeOrName)->orWhere('name', $typeOrName))
            ->first();
    }

    #[Test]
    public function 売上と経費の合計が取得できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $expense = $this->subAccountByTypeOrName($unit, 'expense');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');
        $liability = $this->subAccountByTypeOrName($unit, 'liability');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '売上取引',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 10000],
            ['sub_account_id' => $asset->id,   'type' => 'debit',  'net_amount' => 10000],
        ], $fiscalYear->businessUnit->responsibleUser);

        // 経費 5,000円
        $registrar->register($fiscalYear, [
            'date' => '2025-04-02',
            'description' => '経費取引',
        ], [
            ['sub_account_id' => $expense->id,   'type' => 'debit',  'net_amount' => 5000],
            ['sub_account_id' => $liability->id, 'type' => 'credit', 'net_amount' => 5000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateSummary()['actual'];

        $this->assertSame(10000, $summary['total_income']);
        $this->assertSame(5000, $summary['total_expense']);
        $this->assertSame(5000, $summary['profit']);
    }

    #[Test]
    public function 消費税を含めた金額で売上と経費を集計できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業所']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $expense = $this->subAccountByTypeOrName($unit, 'expense');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');
        $liability = $this->subAccountByTypeOrName($unit, 'liability');

        $registrar = new TransactionRegistrar;

        // 売上 10,000 + 消費税 1,000
        $registrar->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '課税売上',
        ], [
            [
                'sub_account_id' => $revenue->id,
                'type' => 'credit',
                'net_amount' => 10000,
                'tax_amount' => 1000,
                'tax_type' => 'taxable_sales_10',
            ],
            [
                'sub_account_id' => $asset->id,
                'type' => 'debit',
                'net_amount' => 11000,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        // 経費 6,000 + 消費税 600
        $registrar->register($fiscalYear, [
            'date' => '2025-04-02',
            'description' => '課税経費',
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => 'debit',
                'net_amount' => 6000,
                'tax_amount' => 600,
                'tax_type' => 'taxable_purchases_10',
            ],
            [
                'sub_account_id' => $liability->id,
                'type' => 'credit',
                'net_amount' => 6600,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateSummary()['actual'];

        $this->assertSame(11000, $summary['total_income']);
        $this->assertSame(6600, $summary['total_expense']);
        $this->assertSame(4400, $summary['profit']);
    }

    #[Test]
    public function 他の年度の取引は集計に含まれない()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '複数年度テスト']);

        $fy2025 = $unit->createFiscalYear(2025, $user);
        $fy2026 = $unit->createFiscalYear(2026, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');

        $registrar = new TransactionRegistrar;

        // 2025年度の売上
        $registrar->register($fy2025, [
            'date' => '2025-04-01',
            'description' => '売上（2025）',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 10000],
            ['sub_account_id' => $asset->id,   'type' => 'debit',  'net_amount' => 10000],
        ], $fy2025->businessUnit->responsibleUser);

        // 2026年度の売上
        $registrar->register($fy2026, [
            'date' => '2026-04-01',
            'description' => '売上（2026）',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 20000],
            ['sub_account_id' => $asset->id,   'type' => 'debit',  'net_amount' => 20000],
        ], $fy2026->businessUnit->responsibleUser);

        $summary = $fy2025->calculateSummary()['actual'];

        $this->assertSame(10000, $summary['total_income']);
        $this->assertSame(0, $summary['total_expense']);
        $this->assertSame(10000, $summary['profit']);
    }

    #[Test]
    public function 売上のみある場合でも正しく集計できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '売上のみ']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-05-01',
            'description' => '売上のみの取引',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 15000],
            ['sub_account_id' => $asset->id,   'type' => 'debit',  'net_amount' => 15000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateSummary()['actual'];

        $this->assertSame(15000, $summary['total_income']);
        $this->assertSame(0, $summary['total_expense']);
        $this->assertSame(15000, $summary['profit']);
    }

    #[Test]
    public function 経費のみある場合でも正しく集計できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '経費のみ']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $expense = $this->subAccountByTypeOrName($unit, 'expense');
        $liability = $this->subAccountByTypeOrName($unit, 'liability');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-06-01',
            'description' => '経費のみの取引',
        ], [
            ['sub_account_id' => $expense->id,   'type' => 'debit',  'net_amount' => 8000],
            ['sub_account_id' => $liability->id, 'type' => 'credit', 'net_amount' => 8000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateSummary()['actual'];

        $this->assertSame(0, $summary['total_income']);
        $this->assertSame(8000, $summary['total_expense']);
        $this->assertSame(-8000, $summary['profit']);
    }

    #[Test]
    public function 売上も経費もない場合は0円になる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '空の年度']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $summary = $fiscalYear->calculateSummary()['actual'];

        $this->assertSame(0, $summary['total_income']);
        $this->assertSame(0, $summary['total_expense']);
        $this->assertSame(0, $summary['profit']);
    }

    #[Test]
    #[Group('mysql')]
    public function 売上と経費は逆仕訳を差し引いた純額で集計される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '純額集計']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $expense = $this->subAccountByTypeOrName($unit, 'expense');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');
        $liability = $this->subAccountByTypeOrName($unit, 'liability');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '売上',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 10000],
            ['sub_account_id' => $asset->id, 'type' => 'debit', 'net_amount' => 10000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-04-02',
            'description' => '売上値引',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'debit', 'net_amount' => 2000],
            ['sub_account_id' => $asset->id, 'type' => 'credit', 'net_amount' => 2000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-04-03',
            'description' => '経費',
        ], [
            ['sub_account_id' => $expense->id, 'type' => 'debit', 'net_amount' => 5000],
            ['sub_account_id' => $liability->id, 'type' => 'credit', 'net_amount' => 5000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-04-04',
            'description' => '経費戻し',
        ], [
            ['sub_account_id' => $expense->id, 'type' => 'credit', 'net_amount' => 1500],
            ['sub_account_id' => $liability->id, 'type' => 'debit', 'net_amount' => 1500],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateSummary()['actual'];
        $amountSummary = $fiscalYear->calculateAmountSummary()['actual'];

        $this->assertSame(8000, $summary['total_income']);
        $this->assertSame(3500, $summary['total_expense']);
        $this->assertSame(4500, $summary['profit']);

        $this->assertSame([
            'net_amount' => 8000,
            'tax_amount' => 0,
            'gross_amount' => 8000,
        ], $amountSummary['sales']);
        $this->assertSame([
            'net_amount' => 3500,
            'tax_amount' => 0,
            'gross_amount' => 3500,
        ], $amountSummary['expenses']);
    }

    #[Test]
    #[Group('mysql')]
    public function 棚卸振替は棚卸資産ではなく棚卸高調整科目の純額として損益に反映される()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '棚卸損益集計']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $openingInventory = $this->subAccountByTypeOrName($unit, '期首商品（棚卸高）');
        $closingInventory = $this->subAccountByTypeOrName($unit, '期末商品（棚卸高）');
        $inventoryAsset = $this->subAccountByTypeOrName($unit, '棚卸資産');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '期首棚卸の振替',
        ], [
            ['sub_account_id' => $openingInventory->id, 'type' => 'debit', 'net_amount' => 1000],
            ['sub_account_id' => $inventoryAsset->id, 'type' => 'credit', 'net_amount' => 1000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-12-31',
            'description' => '期末棚卸の振替',
        ], [
            ['sub_account_id' => $inventoryAsset->id, 'type' => 'debit', 'net_amount' => 400],
            ['sub_account_id' => $closingInventory->id, 'type' => 'credit', 'net_amount' => 400],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateSummary()['actual'];
        $amountSummary = $fiscalYear->calculateAmountSummary()['actual'];

        $this->assertSame(0, $summary['total_income']);
        $this->assertSame(600, $summary['total_expense']);
        $this->assertSame(-600, $summary['profit']);

        $this->assertSame([
            'net_amount' => 600,
            'tax_amount' => 0,
            'gross_amount' => 600,
        ], $amountSummary['expenses']);
    }

    #[Test]
    public function 実績と予定の売上と経費の合計が取得できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, '売上高');
        $expense = $this->subAccountByTypeOrName($unit, '水道光熱費');
        $asset = $this->subAccountByTypeOrName($unit, 'その他の預金');
        $liability = $this->subAccountByTypeOrName($unit, '預り金');

        $registrar = new TransactionRegistrar;

        // 実績売上 10,000円
        $registrar->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '実績売上',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 10000],
            ['sub_account_id' => $asset->id,   'type' => 'debit',  'net_amount' => 10000],
        ], $fiscalYear->businessUnit->responsibleUser);

        // 実績経費 5,000円
        $registrar->register($fiscalYear, [
            'date' => '2025-04-02',
            'description' => '実績経費',
        ], [
            ['sub_account_id' => $expense->id,   'type' => 'debit',  'net_amount' => 5000],
            ['sub_account_id' => $liability->id, 'type' => 'credit', 'net_amount' => 5000],
        ], $fiscalYear->businessUnit->responsibleUser);

        // 予定売上 20,000円
        $registrar->register($fiscalYear, [
            'date' => '2025-05-01',
            'description' => '予定売上',
            'is_planned' => true,
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 20000],
            ['sub_account_id' => $asset->id,   'type' => 'debit',  'net_amount' => 20000],
        ], $fiscalYear->businessUnit->responsibleUser);

        // 予定経費 3,000円
        $registrar->register($fiscalYear, [
            'date' => '2025-05-02',
            'description' => '予定経費',
            'is_planned' => true,
        ], [
            ['sub_account_id' => $expense->id,   'type' => 'debit',  'net_amount' => 3000],
            ['sub_account_id' => $liability->id, 'type' => 'credit', 'net_amount' => 3000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateSummary();

        $this->assertSame(10000, $summary['actual']['total_income']);
        $this->assertSame(5000, $summary['actual']['total_expense']);
        $this->assertSame(5000, $summary['actual']['profit']);

        $this->assertSame(20000, $summary['planned']['total_income']);
        $this->assertSame(3000, $summary['planned']['total_expense']);
        $this->assertSame(17000, $summary['planned']['profit']);
    }

    #[Test]
    public function 複数の実績売上実績経費予定売上予定経費を合算してnet_tax_grossを集計できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '金額集計テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $expense = $this->subAccountByTypeOrName($unit, 'expense');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');
        $liability = $this->subAccountByTypeOrName($unit, 'liability');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '実績売上1',
        ], [
            [
                'sub_account_id' => $revenue->id,
                'type' => 'credit',
                'net_amount' => 10000,
                'tax_amount' => 1000,
                'tax_type' => 'taxable_sales_10',
            ],
            [
                'sub_account_id' => $asset->id,
                'type' => 'debit',
                'net_amount' => 11000,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-04-03',
            'description' => '実績売上2',
        ], [
            [
                'sub_account_id' => $revenue->id,
                'type' => 'credit',
                'net_amount' => 5000,
                'tax_amount' => 500,
                'tax_type' => 'taxable_sales_10',
            ],
            [
                'sub_account_id' => $asset->id,
                'type' => 'debit',
                'net_amount' => 5500,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-04-02',
            'description' => '実績経費1',
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => 'debit',
                'net_amount' => 6000,
                'tax_amount' => 600,
                'tax_type' => 'taxable_purchases_10',
            ],
            [
                'sub_account_id' => $liability->id,
                'type' => 'credit',
                'net_amount' => 6600,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-04-04',
            'description' => '実績経費2',
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => 'debit',
                'net_amount' => 2000,
                'tax_amount' => 200,
                'tax_type' => 'taxable_purchases_10',
            ],
            [
                'sub_account_id' => $liability->id,
                'type' => 'credit',
                'net_amount' => 2200,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-05-01',
            'description' => '予定売上1',
            'is_planned' => true,
        ], [
            [
                'sub_account_id' => $revenue->id,
                'type' => 'credit',
                'net_amount' => 20000,
                'tax_amount' => 2000,
                'tax_type' => 'taxable_sales_10',
            ],
            [
                'sub_account_id' => $asset->id,
                'type' => 'debit',
                'net_amount' => 22000,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-05-03',
            'description' => '予定売上2',
            'is_planned' => true,
        ], [
            [
                'sub_account_id' => $revenue->id,
                'type' => 'credit',
                'net_amount' => 4000,
                'tax_amount' => 400,
                'tax_type' => 'taxable_sales_10',
            ],
            [
                'sub_account_id' => $asset->id,
                'type' => 'debit',
                'net_amount' => 4400,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-05-02',
            'description' => '予定経費1',
            'is_planned' => true,
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => 'debit',
                'net_amount' => 3000,
                'tax_amount' => 300,
                'tax_type' => 'taxable_purchases_10',
            ],
            [
                'sub_account_id' => $liability->id,
                'type' => 'credit',
                'net_amount' => 3300,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $registrar->register($fiscalYear, [
            'date' => '2025-05-04',
            'description' => '予定経費2',
            'is_planned' => true,
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => 'debit',
                'net_amount' => 1000,
                'tax_amount' => 100,
                'tax_type' => 'taxable_purchases_10',
            ],
            [
                'sub_account_id' => $liability->id,
                'type' => 'credit',
                'net_amount' => 1100,
            ],
        ], $fiscalYear->businessUnit->responsibleUser);

        $summary = $fiscalYear->calculateAmountSummary();

        $this->assertSame([
            'net_amount' => 15000,
            'tax_amount' => 1500,
            'gross_amount' => 16500,
        ], $summary['actual']['sales']);
        $this->assertSame([
            'net_amount' => 8000,
            'tax_amount' => 800,
            'gross_amount' => 8800,
        ], $summary['actual']['expenses']);
        $this->assertSame([
            'net_amount' => 24000,
            'tax_amount' => 2400,
            'gross_amount' => 26400,
        ], $summary['planned']['sales']);
        $this->assertSame([
            'net_amount' => 4000,
            'tax_amount' => 400,
            'gross_amount' => 4400,
        ], $summary['planned']['expenses']);
    }

    #[Test]
    public function inactiveな実績取引は年度集計に含まれない()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'inactive実績集計']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $expense = $this->subAccountByTypeOrName($unit, 'expense');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');
        $liability = $this->subAccountByTypeOrName($unit, 'liability');

        $registrar = new TransactionRegistrar;

        $activeRevenue = $registrar->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '有効な売上',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 10000],
            ['sub_account_id' => $asset->id, 'type' => 'debit', 'net_amount' => 10000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $inactiveExpense = $registrar->register($fiscalYear, [
            'date' => '2025-04-02',
            'description' => '無効化される経費',
        ], [
            ['sub_account_id' => $expense->id, 'type' => 'debit', 'net_amount' => 5000],
            ['sub_account_id' => $liability->id, 'type' => 'credit', 'net_amount' => 5000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $inactiveExpense->deactivate($user, '誤登録');

        $summary = $fiscalYear->calculateSummary()['actual'];

        $this->assertTrue($activeRevenue->fresh()->is_active);
        $this->assertFalse($inactiveExpense->fresh()->is_active);
        $this->assertSame(10000, $summary['total_income']);
        $this->assertSame(0, $summary['total_expense']);
        $this->assertSame(10000, $summary['profit']);
    }

    #[Test]
    public function inactiveな予定取引は金額集計に含まれない()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'inactive予定集計']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $expense = $this->subAccountByTypeOrName($unit, 'expense');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');
        $liability = $this->subAccountByTypeOrName($unit, 'liability');

        $registrar = new TransactionRegistrar;

        $activePlannedRevenue = $registrar->register($fiscalYear, [
            'date' => '2025-05-01',
            'description' => '有効な予定売上',
            'is_planned' => true,
        ], [
            [
                'sub_account_id' => $revenue->id,
                'type' => 'credit',
                'net_amount' => 20000,
                'tax_amount' => 2000,
                'tax_type' => 'taxable_sales_10',
            ],
            ['sub_account_id' => $asset->id, 'type' => 'debit', 'net_amount' => 22000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $inactivePlannedExpense = $registrar->register($fiscalYear, [
            'date' => '2025-05-02',
            'description' => '無効化される予定経費',
            'is_planned' => true,
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => 'debit',
                'net_amount' => 3000,
                'tax_amount' => 300,
                'tax_type' => 'taxable_purchases_10',
            ],
            ['sub_account_id' => $liability->id, 'type' => 'credit', 'net_amount' => 3300],
        ], $fiscalYear->businessUnit->responsibleUser);

        $inactivePlannedExpense->deactivate($user, '取消');

        $summary = $fiscalYear->calculateAmountSummary();

        $this->assertTrue($activePlannedRevenue->fresh()->is_active);
        $this->assertFalse($inactivePlannedExpense->fresh()->is_active);
        $this->assertSame([
            'net_amount' => 20000,
            'tax_amount' => 2000,
            'gross_amount' => 22000,
        ], $summary['planned']['sales']);
        $this->assertSame([
            'net_amount' => 0,
            'tax_amount' => 0,
            'gross_amount' => 0,
        ], $summary['planned']['expenses']);
    }

    #[Test]
    #[Group('mysql')]
    public function only_full_group_byが有効でもダッシュボードを表示できる()
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'ダッシュボード表示テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $revenue = $this->subAccountByTypeOrName($unit, 'revenue');
        $asset = $this->subAccountByTypeOrName($unit, 'asset');

        (new TransactionRegistrar)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '売上取引',
        ], [
            ['sub_account_id' => $revenue->id, 'type' => 'credit', 'net_amount' => 10000],
            ['sub_account_id' => $asset->id, 'type' => 'debit', 'net_amount' => 10000],
        ], $fiscalYear->businessUnit->responsibleUser);

        $executedQueries = [];

        DB::listen(function ($query) use (&$executedQueries): void {
            $executedQueries[] = $query->sql;
        });

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk();

        $this->assertFalse(
            collect($executedQueries)->contains(
                fn (string $sql): bool => str_contains($sql, 'laravel_through_key')
            )
        );
    }
}
