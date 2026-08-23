<?php

namespace Tests\Feature;

use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\TransactionRegistrar;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConsumptionTaxSummaryCalculatorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 有効な実績取引だけを集計対象にする(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ対象取引テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerRevenue($fiscalYear, 11000, '対象売上', $user);
        $this->registerRevenue($fiscalYear, 22000, '予定売上', $user)
            ->forceFill(['is_planned' => true])
            ->save();
        $this->registerExpense($fiscalYear, 5500, '無効経費', $user)
            ->forceFill(['is_active' => false])
            ->save();

        $summary = $fiscalYear->calculateConsumptionTaxSummary();

        $this->assertSame('simulation_exempt', $summary['applicability']['status']);
        $this->assertCount(1, $summary['sales']['items']);
        $this->assertSame('対象売上', $summary['sales']['items'][0]['description']);
        $this->assertSame([], $summary['purchases']['items']);
        $this->assertSame([], $summary['expenses']['items']);
        $this->assertSame([], $summary['fixed_assets']['items']);
    }

    #[Test]
    public function 売上仕入経費固定資産に分類して集計入口を返す(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ分類テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();

        $this->registerRevenue($fiscalYear, 11000, '売上', $user);
        $this->registerPurchase($fiscalYear, 5500, '仕入', $user);
        $this->registerExpense($fiscalYear, 3300, '経費', $user);
        $this->registerFixedAsset($fiscalYear, $user);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();

        $this->assertSame('applicable', $summary['applicability']['status']);
        $this->assertSame('sales', $summary['sales']['items'][0]['category']);
        $this->assertSame('purchase', $summary['purchases']['items'][0]['category']);
        $this->assertSame('expense', $summary['expenses']['items'][0]['category']);
        $this->assertSame('fixed_asset', $summary['fixed_assets']['items'][0]['category']);
        $this->assertSame('売上高', $summary['sales']['items'][0]['account_name']);
        $this->assertSame('仕入金額', $summary['purchases']['items'][0]['account_name']);
        $this->assertSame('消耗品費', $summary['expenses']['items'][0]['account_name']);
        $this->assertSame('車両運搬具', $summary['fixed_assets']['items'][0]['account_name']);
        $this->assertSame(1000, $summary['sales']['items'][0]['tax_amount']);
        $this->assertSame(500, $summary['purchases']['items'][0]['tax_amount']);
        $this->assertSame(300, $summary['expenses']['items'][0]['tax_amount']);
        $this->assertSame(10000, $summary['fixed_assets']['items'][0]['tax_amount']);
    }

    #[Test]
    public function 売上を税区分ごとに集計する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ売上集計テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 10800, '8パーセント売上', $user, JournalEntry::TAX_TYPE_TAXABLE_SALES_8);
        $this->registerRevenue($fiscalYear, 7000, '免税取引売上', $user, JournalEntry::TAX_TYPE_ZERO_RATED);
        $this->registerRevenue($fiscalYear, 5000, '非課税売上', $user, JournalEntry::TAX_TYPE_EXEMPT);
        $this->registerRevenue($fiscalYear, 3000, '不課税売上', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);

        $summary = $fiscalYear->calculateConsumptionTaxSummary()['sales']['summary'];

        $this->assertSame(11000, $summary['standard_rate']['gross_amount']);
        $this->assertSame(1000, $summary['standard_rate']['tax_amount']);
        $this->assertSame(10800, $summary['reduced_rate']['gross_amount']);
        $this->assertSame(800, $summary['reduced_rate']['tax_amount']);
        $this->assertSame(7000, $summary['tax_exempt']['gross_amount']);
        $this->assertNull($summary['tax_exempt']['tax_amount']);
        $this->assertSame(5000, $summary['non_taxable']['gross_amount']);
        $this->assertNull($summary['non_taxable']['tax_amount']);
        $this->assertSame(3000, $summary['out_of_scope']['gross_amount']);
        $this->assertNull($summary['out_of_scope']['tax_amount']);
    }

    #[Test]
    public function 売上集計の合計は帳簿合計と一致する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ売上合計テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 10800, '8パーセント売上', $user, JournalEntry::TAX_TYPE_TAXABLE_SALES_8);
        $this->registerRevenue($fiscalYear, 7000, '免税取引売上', $user, JournalEntry::TAX_TYPE_ZERO_RATED);
        $this->registerRevenue($fiscalYear, 5000, '非課税売上', $user, JournalEntry::TAX_TYPE_EXEMPT);
        $this->registerRevenue($fiscalYear, 3000, '不課税売上', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);

        $summary = $fiscalYear->calculateConsumptionTaxSummary()['sales']['summary'];

        $this->assertSame(36800, $summary['total']['gross_amount']);
        $this->assertSame(1800, $summary['total']['tax_amount']);
        $this->assertSame(
            $summary['standard_rate']['gross_amount']
            + $summary['reduced_rate']['gross_amount']
            + $summary['tax_exempt']['gross_amount']
            + $summary['non_taxable']['gross_amount']
            + $summary['out_of_scope']['gross_amount'],
            $summary['total']['gross_amount'],
        );
    }

    #[Test]
    public function 売上の申告用内訳を税率ごとに返す(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ売上消費税内訳テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 10800, '8パーセント売上', $user, JournalEntry::TAX_TYPE_TAXABLE_SALES_8);

        $salesTaxCalculation = $fiscalYear->calculateConsumptionTaxSummary()['sales_tax_calculation'];
        $standardRate = collect($salesTaxCalculation['rates'])->firstWhere('tax_type', JournalEntry::TAX_TYPE_TAXABLE_SALES_10);
        $reducedRate = collect($salesTaxCalculation['rates'])->firstWhere('tax_type', JournalEntry::TAX_TYPE_TAXABLE_SALES_8);

        $this->assertSame('reverse', $salesTaxCalculation['method']);
        $this->assertSame('10%', $standardRate['label']);
        $this->assertSame(11000, $standardRate['gross_amount']);
        $this->assertSame(10000, $standardRate['taxable_transfer_amount']);
        $this->assertSame(10000, $standardRate['tax_base_amount']);
        $this->assertSame(780, $standardRate['national_tax_amount']);
        $this->assertSame(1000, $standardRate['sales_tax_amount']);
        $this->assertSame('8%', $reducedRate['label']);
        $this->assertSame(10800, $reducedRate['gross_amount']);
        $this->assertSame(10000, $reducedRate['taxable_transfer_amount']);
        $this->assertSame(10000, $reducedRate['tax_base_amount']);
        $this->assertSame(624, $reducedRate['national_tax_amount']);
        $this->assertSame(800, $reducedRate['sales_tax_amount']);
        $this->assertSame(21800, $salesTaxCalculation['total']['gross_amount']);
        $this->assertSame(20000, $salesTaxCalculation['total']['taxable_transfer_amount']);
        $this->assertSame(20000, $salesTaxCalculation['total']['tax_base_amount']);
        $this->assertSame(1404, $salesTaxCalculation['total']['national_tax_amount']);
        $this->assertSame(1800, $salesTaxCalculation['total']['sales_tax_amount']);
    }

    #[Test]
    public function 売上税額計算では課税標準額の1000円未満切り捨てを内部計算に使う(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ売上消費税端数テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();

        $this->registerRevenue($fiscalYear, 11055, '端数あり10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 10855, '端数あり8パーセント売上', $user, JournalEntry::TAX_TYPE_TAXABLE_SALES_8);

        $generalPaymentCalculation = $fiscalYear->calculateConsumptionTaxSummary()['payment_calculations']['general'];

        $this->assertSame(1800, $generalPaymentCalculation['sales_tax_amount']);
    }

    #[Test]
    public function 本則課税は差引税額と地方消費税を100円未満切捨てで計算する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '本則課税納付額計算テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();

        $this->registerRevenue($fiscalYear, 3_300_000, '売上', $user);
        $this->registerPurchase($fiscalYear, 5_555, '少額仕入', $user);

        $general = $fiscalYear->calculateConsumptionTaxSummary()['payment_calculations']['general'];

        $this->assertSame(300_000, $general['sales_tax_amount']);
        $this->assertSame(505, $general['input_tax_amount']);
        $this->assertSame(234_000, $general['national_tax']['sales_tax_amount']);
        $this->assertSame(393, $general['national_tax']['input_tax_amount']);
        $this->assertSame(233_600, $general['national_tax']['payable']);
        $this->assertSame(0, $general['national_tax']['refund']);
        $this->assertSame(65_800, $general['local_tax']['payable']);
        $this->assertSame(0, $general['local_tax']['refund']);
        $this->assertSame(299_400, $general['total_payable']);
        $this->assertSame(0, $general['total_refund']);
    }

    #[Test]
    public function 本則課税は控除不足のとき国税と地方消費税の還付額を円単位で返す(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '本則課税還付額計算テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $fiscalYear->forceFill(['is_taxable' => true])->save();

        $this->registerPurchase($fiscalYear, 5_555, '少額仕入', $user);

        $general = $fiscalYear->calculateConsumptionTaxSummary()['payment_calculations']['general'];

        $this->assertSame(0, $general['sales_tax_amount']);
        $this->assertSame(505, $general['input_tax_amount']);
        $this->assertSame(0, $general['national_tax']['sales_tax_amount']);
        $this->assertSame(393, $general['national_tax']['input_tax_amount']);
        $this->assertSame(0, $general['national_tax']['payable']);
        $this->assertSame(393, $general['national_tax']['refund']);
        $this->assertSame(0, $general['local_tax']['payable']);
        $this->assertSame(110, $general['local_tax']['refund']);
        $this->assertSame(0, $general['total_payable']);
        $this->assertSame(503, $general['total_refund']);
    }

    #[Test]
    public function 仕入税額を積上げ計算で税率ごとに算出する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ仕入税額積上げテスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerPurchase($fiscalYear, 11000, '10パーセント仕入', $user);
        $this->registerExpense($fiscalYear, 10800, '8パーセント経費', $user, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8);
        $this->registerPurchase($fiscalYear, 3000, '不課税仕入', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);

        $inputTaxDeduction = $fiscalYear->calculateConsumptionTaxSummary()['input_tax_deduction'];

        $this->assertSame('itemized', $inputTaxDeduction['method']);
        $this->assertSame(11000, $inputTaxDeduction['standard_rate']['gross_amount']);
        $this->assertSame(1000, $inputTaxDeduction['standard_rate']['tax_amount']);
        $this->assertSame(10800, $inputTaxDeduction['reduced_rate']['gross_amount']);
        $this->assertSame(800, $inputTaxDeduction['reduced_rate']['tax_amount']);
        $this->assertSame(0, $inputTaxDeduction['transitional_purchase_amount']);
        $this->assertSame(0, $inputTaxDeduction['transitional_deemed_tax_amount']);
        $this->assertSame(21800, $inputTaxDeduction['total']['gross_amount']);
        $this->assertSame(1800, $inputTaxDeduction['total']['tax_amount']);
    }

    #[Test]
    public function 仕入税額計算は経過措置の対象額と控除税額を返す(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ仕入税額控除後按分テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $nonQualified = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);

        $this->registerPurchase($fiscalYear, 11000, '経過措置仕入', $user, counterpartyId: $nonQualified->id);

        $inputTaxDeduction = $fiscalYear->calculateConsumptionTaxSummary()['input_tax_deduction'];

        $this->assertSame(11000, $inputTaxDeduction['standard_rate']['gross_amount']);
        $this->assertSame(800, $inputTaxDeduction['standard_rate']['tax_amount']);
        $this->assertSame(11000, $inputTaxDeduction['transitional_purchase_amount']);
        $this->assertSame(800, $inputTaxDeduction['transitional_deemed_tax_amount']);
        $this->assertSame(800, $inputTaxDeduction['total']['tax_amount']);
    }

    #[Test]
    public function 仕入の基本マトリクスを作る(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ仕入マトリクステスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerPurchase($fiscalYear, 5500, '10パーセント仕入', $user);
        $this->registerPurchase($fiscalYear, 1080, '8パーセント仕入', $user, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8);
        $this->registerPurchase($fiscalYear, 2000, '非課税仕入', $user, JournalEntry::TAX_TYPE_EXEMPT);
        $this->registerPurchase($fiscalYear, 3000, '不課税仕入', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);

        $matrix = $fiscalYear->calculateConsumptionTaxSummary()['purchases']['matrix'];

        $this->assertSame(5500, $matrix['standard_rate']['gross_amount']);
        $this->assertSame(500, $matrix['standard_rate']['tax_amount']);
        $this->assertSame(1080, $matrix['reduced_rate']['gross_amount']);
        $this->assertSame(80, $matrix['reduced_rate']['tax_amount']);
        $this->assertSame(0, $matrix['tax_exempt']['gross_amount']);
        $this->assertSame(2000, $matrix['non_taxable']['gross_amount']);
        $this->assertSame(3000, $matrix['out_of_scope']['gross_amount']);
    }

    #[Test]
    public function 課税仕入れを税込一万円未満と以上に分類する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ一万円分類テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerPurchase($fiscalYear, 9900, '1万円未満の仕入', $user);
        $this->registerPurchase($fiscalYear, 10000, '1万円以上の仕入', $user);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();
        $items = $summary['purchases']['items'];
        $matrix = $summary['purchases']['matrix'];
        $belowRow = $this->findMatrixRow(
            $matrix,
            'below_ten_thousand_yen',
            'not_applicable',
            null,
            null,
            'small_purchase_special',
        );
        $atOrAboveRow = $this->findMatrixRow($matrix, 'at_or_above_ten_thousand_yen', 'with_invoice', null, 'default_assumption');

        $this->assertSame('below_ten_thousand_yen', $items[0]['amount_class']);
        $this->assertSame('at_or_above_ten_thousand_yen', $items[1]['amount_class']);
        $this->assertSame('not_applicable', $items[0]['invoice_class']);
        $this->assertNull($items[0]['invoice_reason']);
        $this->assertSame('with_invoice', $items[0]['source_invoice_class']);
        $this->assertSame('default_assumption', $items[0]['source_invoice_reason']);
        $this->assertSame(100, $items[0]['deduction_rate']);
        $this->assertSame('small_purchase_special', $items[0]['deduction_reason']);
        $this->assertSame(900, $items[0]['tax_amount_used']);
        $this->assertSame(9900, $belowRow['standard_rate']['gross_amount']);
        $this->assertSame(900, $belowRow['standard_rate']['tax_amount']);
        $this->assertSame(900, $belowRow['standard_rate']['tax_amount_used']);
        $this->assertSame(9900, $belowRow['gross_total']);
        $this->assertSame(['small_purchase_business_requirement'], $belowRow['assumption_notes']);
        $this->assertSame(10000, $atOrAboveRow['standard_rate']['gross_amount']);
        $this->assertSame(910, $atOrAboveRow['standard_rate']['tax_amount']);
        $this->assertSame(10000, $atOrAboveRow['gross_total']);
    }

    #[Test]
    public function 一万円判定は取引単位の課税仕入合計で行う(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ取引単位テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $fiscalYear->registerTransaction([
            'date' => '2025-06-10',
            'description' => '同一取引内の仕入と経費',
        ], [
            [
                'sub_account_id' => $unit->getAccountByName('仕入金額')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 5500,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $unit->getAccountByName('消耗品費')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 5500,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $unit->getAccountByName('現金')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => 11000,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $user, new TransactionRegistrar);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();

        $this->assertSame('at_or_above_ten_thousand_yen', $summary['purchases']['items'][0]['amount_class']);
        $this->assertSame('at_or_above_ten_thousand_yen', $summary['expenses']['items'][0]['amount_class']);
        $this->assertSame(
            5500,
            $this->findMatrixRow($summary['purchases']['matrix'], 'at_or_above_ten_thousand_yen', 'with_invoice', null, 'default_assumption')['gross_total'],
        );
        $this->assertSame(
            5500,
            $this->findMatrixRow($summary['expenses']['matrix'], 'at_or_above_ten_thousand_yen', 'with_invoice', null, 'default_assumption')['gross_total'],
        );
    }

    #[Test]
    public function 課税仕入れをinvoiceありなしに分類する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリinvoice分類テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $qualified = Counterparty::factory()->qualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '適格先',
        ]);
        $nonQualified = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);
        $unknown = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '不明先',
        ]);

        $this->registerPurchase($fiscalYear, 11000, '適格仕入', $user, counterpartyId: $qualified->id);
        $this->registerPurchase($fiscalYear, 7700, '非適格仕入', $user, counterpartyId: $nonQualified->id);
        $this->registerPurchase($fiscalYear, 6600, '不明仕入', $user, counterpartyId: $unknown->id);
        $this->registerPurchase($fiscalYear, 5500, '取引先なし仕入', $user);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();
        $items = collect($summary['purchases']['items'])->keyBy('description');
        $qualifiedRow = $this->findMatrixRow($summary['purchases']['matrix'], 'at_or_above_ten_thousand_yen', 'with_invoice', null, 'explicit_qualified');
        $smallPurchaseRow = $this->findMatrixRow(
            $summary['purchases']['matrix'],
            'below_ten_thousand_yen',
            'not_applicable',
            null,
            null,
            'small_purchase_special',
        );

        $this->assertSame('with_invoice', $items['適格仕入']['invoice_class']);
        $this->assertSame('explicit_qualified', $items['適格仕入']['invoice_reason']);
        $this->assertSame(100, $items['適格仕入']['deduction_rate']);
        $this->assertSame('invoice_class_full_deduction', $items['適格仕入']['deduction_reason']);
        $this->assertSame(1000, $items['適格仕入']['tax_amount_used']);
        $this->assertSame('not_applicable', $items['非適格仕入']['invoice_class']);
        $this->assertNull($items['非適格仕入']['invoice_reason']);
        $this->assertSame('without_invoice', $items['非適格仕入']['source_invoice_class']);
        $this->assertSame('explicit_non_qualified', $items['非適格仕入']['source_invoice_reason']);
        $this->assertNull($items['非適格仕入']['rule_period']);
        $this->assertSame(100, $items['非適格仕入']['deduction_rate']);
        $this->assertSame('small_purchase_special', $items['非適格仕入']['deduction_reason']);
        $this->assertSame(700, $items['非適格仕入']['tax_amount_used']);
        $this->assertSame('not_applicable', $items['不明仕入']['invoice_class']);
        $this->assertNull($items['不明仕入']['invoice_reason']);
        $this->assertSame('with_invoice', $items['不明仕入']['source_invoice_class']);
        $this->assertSame('default_assumption', $items['不明仕入']['source_invoice_reason']);
        $this->assertSame(100, $items['不明仕入']['deduction_rate']);
        $this->assertSame('small_purchase_special', $items['不明仕入']['deduction_reason']);
        $this->assertSame(600, $items['不明仕入']['tax_amount_used']);
        $this->assertSame('not_applicable', $items['取引先なし仕入']['invoice_class']);
        $this->assertNull($items['取引先なし仕入']['invoice_reason']);
        $this->assertSame('with_invoice', $items['取引先なし仕入']['source_invoice_class']);
        $this->assertSame('default_assumption', $items['取引先なし仕入']['source_invoice_reason']);
        $this->assertSame(100, $items['取引先なし仕入']['deduction_rate']);
        $this->assertSame('small_purchase_special', $items['取引先なし仕入']['deduction_reason']);
        $this->assertSame(500, $items['取引先なし仕入']['tax_amount_used']);
        $this->assertSame(11000, $qualifiedRow['gross_total']);
        $this->assertSame(7700 + 6600 + 5500, $smallPurchaseRow['gross_total']);
        $this->assertSame(1000, $qualifiedRow['standard_rate']['tax_amount_used']);
        $this->assertSame(700 + 600 + 500, $smallPurchaseRow['standard_rate']['tax_amount_used']);
        $this->assertSame(['small_purchase_business_requirement'], $smallPurchaseRow['assumption_notes']);
    }

    #[Test]
    public function 年度途中で状態変更した取引先は取引日時点のinvoice状態で分類する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリinvoice履歴テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '切替先',
        ]);

        $counterparty->setQualificationStatus(
            Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED,
            $user,
            new Carbon('2025-01-01'),
        );
        $counterparty->setQualificationStatus(
            Counterparty::QUALIFICATION_STATUS_QUALIFIED,
            $user,
            new Carbon('2025-07-01'),
        );

        $this->registerPurchase($fiscalYear, 11000, '前半仕入', $user, date: '2025-03-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear, 11000, '後半仕入', $user, date: '2025-08-10', counterpartyId: $counterparty->id);

        $items = collect($fiscalYear->calculateConsumptionTaxSummary()['purchases']['items'])->keyBy('description');

        $this->assertSame('without_invoice', $items['前半仕入']['invoice_class']);
        $this->assertSame('explicit_non_qualified', $items['前半仕入']['invoice_reason']);
        $this->assertSame('2023-10-01_to_2026-09-30', $items['前半仕入']['rule_period']);
        $this->assertSame(80, $items['前半仕入']['deduction_rate']);
        $this->assertSame('transitional_measure', $items['前半仕入']['deduction_reason']);
        $this->assertSame(800, $items['前半仕入']['tax_amount_used']);
        $this->assertSame('with_invoice', $items['後半仕入']['invoice_class']);
        $this->assertSame('explicit_qualified', $items['後半仕入']['invoice_reason']);
        $this->assertSame(100, $items['後半仕入']['deduction_rate']);
        $this->assertSame('invoice_class_full_deduction', $items['後半仕入']['deduction_reason']);
        $this->assertSame(1000, $items['後半仕入']['tax_amount_used']);
    }

    #[Test]
    public function インボイス制度開始前の課税仕入れは判定対象外として全額控除扱いにする(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ制度開始前テスト']);
        $fiscalYear = $unit->createFiscalYear(2023, $user);
        $counterparty = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '制度前取引先',
        ]);

        $this->registerPurchase($fiscalYear, 11000, '制度開始前仕入', $user, date: '2023-09-30', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear, 11000, '制度開始後仕入', $user, date: '2023-10-01', counterpartyId: $counterparty->id);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();
        $items = collect($summary['purchases']['items'])->keyBy('description');
        $preInvoiceRow = $this->findMatrixRow($summary['purchases']['matrix'], 'at_or_above_ten_thousand_yen', 'not_applicable');
        $transitionalRow = $this->findMatrixRow(
            $summary['purchases']['matrix'],
            'at_or_above_ten_thousand_yen',
            'without_invoice',
            '2023-10-01_to_2026-09-30',
            'explicit_non_qualified',
        );

        $this->assertSame('not_applicable', $items['制度開始前仕入']['invoice_class']);
        $this->assertNull($items['制度開始前仕入']['invoice_reason']);
        $this->assertSame(100, $items['制度開始前仕入']['deduction_rate']);
        $this->assertSame('pre_invoice_system', $items['制度開始前仕入']['deduction_reason']);
        $this->assertSame(1000, $items['制度開始前仕入']['tax_amount_used']);
        $this->assertSame('without_invoice', $items['制度開始後仕入']['invoice_class']);
        $this->assertSame(80, $items['制度開始後仕入']['deduction_rate']);
        $this->assertSame('transitional_measure', $items['制度開始後仕入']['deduction_reason']);
        $this->assertSame(800, $items['制度開始後仕入']['tax_amount_used']);
        $this->assertSame(11000, $preInvoiceRow['gross_total']);
        $this->assertSame(1000, $preInvoiceRow['standard_rate']['tax_amount_used']);
        $this->assertSame(11000, $transitionalRow['gross_total']);
        $this->assertSame(800, $transitionalRow['standard_rate']['tax_amount_used']);
    }

    #[Test]
    public function インボイス制度開始前はqualified_unknown取引先なしでも全額控除扱いにする(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ制度開始前分類網羅テスト']);
        $fiscalYear = $unit->createFiscalYear(2023, $user);
        $qualified = Counterparty::factory()->qualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '適格先',
        ]);
        $unknown = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '不明先',
        ]);

        $this->registerPurchase($fiscalYear, 11000, '適格制度前仕入', $user, date: '2023-09-15', counterpartyId: $qualified->id);
        $this->registerPurchase($fiscalYear, 11000, '不明制度前仕入', $user, date: '2023-09-16', counterpartyId: $unknown->id);
        $this->registerPurchase($fiscalYear, 11000, '取引先なし制度前仕入', $user, date: '2023-09-17');

        $items = collect($fiscalYear->calculateConsumptionTaxSummary()['purchases']['items'])->keyBy('description');

        $this->assertSame('not_applicable', $items['適格制度前仕入']['invoice_class']);
        $this->assertNull($items['適格制度前仕入']['invoice_reason']);
        $this->assertSame(100, $items['適格制度前仕入']['deduction_rate']);
        $this->assertSame('pre_invoice_system', $items['適格制度前仕入']['deduction_reason']);
        $this->assertSame(1000, $items['適格制度前仕入']['tax_amount_used']);
        $this->assertSame('not_applicable', $items['不明制度前仕入']['invoice_class']);
        $this->assertNull($items['不明制度前仕入']['invoice_reason']);
        $this->assertSame(1000, $items['不明制度前仕入']['tax_amount_used']);
        $this->assertSame('not_applicable', $items['取引先なし制度前仕入']['invoice_class']);
        $this->assertNull($items['取引先なし制度前仕入']['invoice_reason']);
        $this->assertSame(1000, $items['取引先なし制度前仕入']['tax_amount_used']);
    }

    #[Test]
    public function インボイス制度開始前の経費と固定資産も全額控除扱いにする(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ制度開始前経費固定資産テスト']);
        $fiscalYear = $unit->createFiscalYear(2023, $user);

        $this->registerExpense($fiscalYear, 11000, '制度開始前経費', $user, date: '2023-09-20');
        $this->registerFixedAsset($fiscalYear, $user, acquisitionDate: '2023-09-25');

        $summary = $fiscalYear->calculateConsumptionTaxSummary();

        $this->assertSame('not_applicable', $summary['expenses']['items'][0]['invoice_class']);
        $this->assertSame(100, $summary['expenses']['items'][0]['deduction_rate']);
        $this->assertSame('pre_invoice_system', $summary['expenses']['items'][0]['deduction_reason']);
        $this->assertSame(1000, $summary['expenses']['items'][0]['tax_amount_used']);
        $this->assertSame('not_applicable', $summary['fixed_assets']['items'][0]['invoice_class']);
        $this->assertSame(100, $summary['fixed_assets']['items'][0]['deduction_rate']);
        $this->assertSame('pre_invoice_system', $summary['fixed_assets']['items'][0]['deduction_reason']);
        $this->assertSame(10000, $summary['fixed_assets']['items'][0]['tax_amount_used']);
    }

    #[Test]
    public function インボイス制度開始前の八パーセント仕入れも全額控除扱いにする(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ制度開始前八パーセントテスト']);
        $fiscalYear = $unit->createFiscalYear(2023, $user);

        $this->registerPurchase(
            $fiscalYear,
            1080,
            '制度開始前8パーセント仕入',
            $user,
            JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8,
            date: '2023-09-18',
        );

        $summary = $fiscalYear->calculateConsumptionTaxSummary();
        $item = $summary['purchases']['items'][0];
        $row = $this->findMatrixRow($summary['purchases']['matrix'], 'below_ten_thousand_yen', 'not_applicable');

        $this->assertSame('not_applicable', $item['invoice_class']);
        $this->assertSame(80, $item['tax_amount_used']);
        $this->assertSame(80, $row['reduced_rate']['tax_amount_used']);
        $this->assertSame(1080, $row['gross_total']);
    }

    #[Test]
    public function invoiceなし仕入れに経過措置の控除率を適用する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ経過措置率テスト']);
        $counterparty = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);

        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2027 = $unit->createFiscalYear(2027, $user);
        $fiscalYear2029 = $unit->createFiscalYear(2029, $user);
        $fiscalYear2030 = $unit->createFiscalYear(2030, $user);
        $fiscalYear2031 = $unit->createFiscalYear(2031, $user);

        $this->registerPurchase($fiscalYear2025, 11000, '80パーセント期間', $user, date: '2025-06-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear2027, 11000, '70パーセント期間', $user, date: '2027-02-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear2029, 11000, '50パーセント期間', $user, date: '2029-02-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear2030, 11000, '30パーセント期間', $user, date: '2030-12-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear2031, 11000, '終了後期間', $user, date: '2031-10-01', counterpartyId: $counterparty->id);

        $items = collect([
            ...$fiscalYear2025->calculateConsumptionTaxSummary()['purchases']['items'],
            ...$fiscalYear2027->calculateConsumptionTaxSummary()['purchases']['items'],
            ...$fiscalYear2029->calculateConsumptionTaxSummary()['purchases']['items'],
            ...$fiscalYear2030->calculateConsumptionTaxSummary()['purchases']['items'],
            ...$fiscalYear2031->calculateConsumptionTaxSummary()['purchases']['items'],
        ])->keyBy('description');

        $this->assertSame('2023-10-01_to_2026-09-30', $items['80パーセント期間']['rule_period']);
        $this->assertSame(80, $items['80パーセント期間']['deduction_rate']);
        $this->assertSame('transitional_measure', $items['80パーセント期間']['deduction_reason']);
        $this->assertSame(800, $items['80パーセント期間']['tax_amount_used']);
        $this->assertSame('2026-10-01_to_2028-09-30', $items['70パーセント期間']['rule_period']);
        $this->assertSame(70, $items['70パーセント期間']['deduction_rate']);
        $this->assertSame(700, $items['70パーセント期間']['tax_amount_used']);
        $this->assertSame('2028-10-01_to_2030-09-30', $items['50パーセント期間']['rule_period']);
        $this->assertSame(50, $items['50パーセント期間']['deduction_rate']);
        $this->assertSame(500, $items['50パーセント期間']['tax_amount_used']);
        $this->assertSame('2030-10-01_to_2031-09-30', $items['30パーセント期間']['rule_period']);
        $this->assertSame(30, $items['30パーセント期間']['deduction_rate']);
        $this->assertSame(300, $items['30パーセント期間']['tax_amount_used']);
        $this->assertSame('2031-10-01_or_later', $items['終了後期間']['rule_period']);
        $this->assertSame(0, $items['終了後期間']['deduction_rate']);
        $this->assertSame('no_deduction', $items['終了後期間']['deduction_reason']);
        $this->assertSame(0, $items['終了後期間']['tax_amount_used']);
    }

    #[Test]
    public function 少額特例はinvoice判定より前に適用し元のinvoice状態を保持する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ少額特例テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $counterparty = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);

        $this->registerPurchase($fiscalYear, 7700, '少額特例仕入', $user, date: '2025-04-10', counterpartyId: $counterparty->id);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();
        $item = $summary['purchases']['items'][0];
        $row = $this->findMatrixRow(
            $summary['purchases']['matrix'],
            'below_ten_thousand_yen',
            'not_applicable',
            null,
            null,
            'small_purchase_special',
        );

        $this->assertSame('not_applicable', $item['invoice_class']);
        $this->assertNull($item['invoice_reason']);
        $this->assertSame('without_invoice', $item['source_invoice_class']);
        $this->assertSame('explicit_non_qualified', $item['source_invoice_reason']);
        $this->assertNull($item['rule_period']);
        $this->assertSame(100, $item['deduction_rate']);
        $this->assertSame('small_purchase_special', $item['deduction_reason']);
        $this->assertSame(700, $item['tax_amount_used']);
        $this->assertSame('-', $row['invoice_class_label']);
        $this->assertSame('少額特例', $row['rule_period_label']);
        $this->assertSame(['small_purchase_business_requirement'], $row['assumption_notes']);
    }

    #[Test]
    public function 少額特例は対象期間外には適用しない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ少額特例期間外テスト']);
        $fiscalYear = $unit->createFiscalYear(2029, $user);
        $counterparty = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);

        $this->registerPurchase($fiscalYear, 7700, '対象期間外仕入', $user, date: '2029-10-01', counterpartyId: $counterparty->id);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();
        $item = $summary['purchases']['items'][0];
        $row = $this->findMatrixRow(
            $summary['purchases']['matrix'],
            'below_ten_thousand_yen',
            'without_invoice',
            '2028-10-01_to_2030-09-30',
            'explicit_non_qualified',
            'transitional_measure',
        );

        $this->assertSame('without_invoice', $item['invoice_class']);
        $this->assertSame('explicit_non_qualified', $item['invoice_reason']);
        $this->assertSame('without_invoice', $item['source_invoice_class']);
        $this->assertSame('explicit_non_qualified', $item['source_invoice_reason']);
        $this->assertSame('2028-10-01_to_2030-09-30', $item['rule_period']);
        $this->assertSame(50, $item['deduction_rate']);
        $this->assertSame('transitional_measure', $item['deduction_reason']);
        $this->assertSame(350, $item['tax_amount_used']);
        $this->assertSame(['transitional_annual_cap'], $row['assumption_notes']);
    }

    #[Test]
    public function 経過措置の境界日で控除率が切り替わる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ経過措置境界テスト']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);
        $counterparty = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);

        $this->registerPurchase($fiscalYear, 11000, '境界前', $user, date: '2026-09-30', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear, 11000, '境界後', $user, date: '2026-10-01', counterpartyId: $counterparty->id);

        $items = collect($fiscalYear->calculateConsumptionTaxSummary()['purchases']['items'])->keyBy('description');

        $this->assertSame(80, $items['境界前']['deduction_rate']);
        $this->assertSame('2023-10-01_to_2026-09-30', $items['境界前']['rule_period']);
        $this->assertSame(70, $items['境界後']['deduction_rate']);
        $this->assertSame('2026-10-01_to_2028-09-30', $items['境界後']['rule_period']);
    }

    #[Test]
    public function 同一年度で控除率が変わるとmatrixの行を分ける(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ経過措置行分割テスト']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);
        $counterparty = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);

        $this->registerPurchase($fiscalYear, 11000, '80パーセント行', $user, date: '2026-09-30', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear, 11000, '70パーセント行', $user, date: '2026-10-01', counterpartyId: $counterparty->id);

        $matrix = $fiscalYear->calculateConsumptionTaxSummary()['purchases']['matrix'];
        $rows = collect($matrix['rows'])
            ->filter(fn (array $row): bool => $row['invoice_class'] === 'without_invoice')
            ->values();

        $this->assertCount(2, $rows);
        $this->assertSame(
            ['2023-10-01_to_2026-09-30', '2026-10-01_to_2028-09-30'],
            $rows->pluck('rule_period')->all(),
        );
        $this->assertSame([800, 700], $rows->pluck('standard_rate.tax_amount_used')->all());
    }

    #[Test]
    public function 経過措置行には課税期間開始日に応じた上限前提を保持する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ経過措置上限テスト']);
        $counterparty = Counterparty::factory()->nonQualified()->create([
            'business_unit_id' => $unit->id,
            'name' => '非適格先',
        ]);

        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2026 = $unit->createFiscalYear(2026, $user);
        $fiscalYear2027 = $unit->createFiscalYear(2027, $user);

        $this->registerPurchase($fiscalYear2024, 11000, '2024年分', $user, date: '2024-10-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear2025, 11000, '2025年分', $user, date: '2025-10-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear2026, 11000, '2026年分', $user, date: '2026-10-10', counterpartyId: $counterparty->id);
        $this->registerPurchase($fiscalYear2027, 11000, '2027年分', $user, date: '2027-10-10', counterpartyId: $counterparty->id);

        $row2024 = $this->findMatrixRow(
            $fiscalYear2024->calculateConsumptionTaxSummary()['purchases']['matrix'],
            'at_or_above_ten_thousand_yen',
            'without_invoice',
            '2023-10-01_to_2026-09-30',
            'explicit_non_qualified',
        );
        $row2025 = $this->findMatrixRow(
            $fiscalYear2025->calculateConsumptionTaxSummary()['purchases']['matrix'],
            'at_or_above_ten_thousand_yen',
            'without_invoice',
            '2023-10-01_to_2026-09-30',
            'explicit_non_qualified',
        );
        $row2026 = $this->findMatrixRow(
            $fiscalYear2026->calculateConsumptionTaxSummary()['purchases']['matrix'],
            'at_or_above_ten_thousand_yen',
            'without_invoice',
            '2026-10-01_to_2028-09-30',
            'explicit_non_qualified',
        );
        $row2027 = $this->findMatrixRow(
            $fiscalYear2027->calculateConsumptionTaxSummary()['purchases']['matrix'],
            'at_or_above_ten_thousand_yen',
            'without_invoice',
            '2026-10-01_to_2028-09-30',
            'explicit_non_qualified',
        );

        $this->assertSame([], $row2024['assumption_notes']);
        $this->assertNull($row2024['transitional_annual_cap']);
        $this->assertSame(['transitional_annual_cap'], $row2025['assumption_notes']);
        $this->assertSame(1000000000, $row2025['transitional_annual_cap']);
        $this->assertSame(['transitional_annual_cap'], $row2026['assumption_notes']);
        $this->assertSame(1000000000, $row2026['transitional_annual_cap']);
        $this->assertSame(['transitional_annual_cap'], $row2027['assumption_notes']);
        $this->assertSame(100000000, $row2027['transitional_annual_cap']);
    }

    #[Test]
    public function 棚卸振替は仕入経費マトリクスの両方から除外する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ棚卸除外テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerPurchase($fiscalYear, 77338, '仕入', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);
        $this->registerExpense($fiscalYear, 4011539, '経費', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);
        $this->registerOpeningInventoryAdjustment($fiscalYear, 27000, $user);
        $this->registerClosingInventoryAdjustment($fiscalYear, 9000, $user);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();

        $this->assertSame(77338, $summary['purchases']['matrix']['out_of_scope']['gross_amount']);
        $this->assertSame(77338, $summary['purchases']['matrix']['total']['gross_amount']);
        $this->assertSame(4011539, $summary['expenses']['matrix']['out_of_scope']['gross_amount']);
        $this->assertSame(4011539, $summary['expenses']['matrix']['total']['gross_amount']);
        $this->assertCount(1, $summary['purchases']['items']);
        $this->assertCount(1, $summary['expenses']['items']);
    }

    #[Test]
    public function 経費の基本マトリクスを作る(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ経費マトリクステスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerExpense($fiscalYear, 3300, '10パーセント経費', $user);
        $this->registerExpense($fiscalYear, 1080, '8パーセント経費', $user, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8);
        $this->registerExpense($fiscalYear, 2000, '免税経費', $user, JournalEntry::TAX_TYPE_ZERO_RATED);
        $this->registerExpense($fiscalYear, 3000, '不課税経費', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);

        $matrix = $fiscalYear->calculateConsumptionTaxSummary()['expenses']['matrix'];

        $this->assertSame(3300, $matrix['standard_rate']['gross_amount']);
        $this->assertSame(300, $matrix['standard_rate']['tax_amount']);
        $this->assertSame(1080, $matrix['reduced_rate']['gross_amount']);
        $this->assertSame(80, $matrix['reduced_rate']['tax_amount']);
        $this->assertSame(2000, $matrix['tax_exempt']['gross_amount']);
        $this->assertSame(3000, $matrix['out_of_scope']['gross_amount']);
    }

    #[Test]
    public function 固定資産の基本マトリクスを作る(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ固定資産マトリクステスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerFixedAsset($fiscalYear, $user);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();
        $matrix = $summary['fixed_assets']['matrix'];
        $item = $summary['fixed_assets']['items'][0];
        $row = $this->findMatrixRow($matrix, 'at_or_above_ten_thousand_yen', 'with_invoice', null, 'default_assumption');

        $this->assertSame(110000, $matrix['standard_rate']['gross_amount']);
        $this->assertSame(10000, $matrix['standard_rate']['tax_amount']);
        $this->assertSame(110000, $matrix['total']['gross_amount']);
        $this->assertSame(10000, $matrix['total']['tax_amount']);
        $this->assertSame(110000, $row['standard_rate']['gross_amount']);
        $this->assertSame('with_invoice', $item['invoice_class']);
        $this->assertSame('default_assumption', $item['invoice_reason']);
        $this->assertSame(100, $item['deduction_rate']);
        $this->assertSame('invoice_class_full_deduction', $item['deduction_reason']);
        $this->assertSame(10000, $item['tax_amount_used']);
        $this->assertSame(10000, $row['standard_rate']['tax_amount_used']);
    }

    #[Test]
    public function 仕入経費固定資産のマトリクス合計は帳簿合計と一致する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリマトリクス合計テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->registerPurchase($fiscalYear, 5500, '仕入', $user);
        $this->registerExpense($fiscalYear, 3300, '経費', $user);
        $this->registerFixedAsset($fiscalYear, $user);

        $summary = $fiscalYear->calculateConsumptionTaxSummary();

        $this->assertSame(5500, $summary['purchases']['matrix']['total']['gross_amount']);
        $this->assertSame(3300, $summary['expenses']['matrix']['total']['gross_amount']);
        $this->assertSame(110000, $summary['fixed_assets']['matrix']['total']['gross_amount']);
        $this->assertSame(500, $summary['purchases']['matrix']['total']['tax_amount']);
        $this->assertSame(300, $summary['expenses']['matrix']['total']['tax_amount']);
        $this->assertSame(10000, $summary['fixed_assets']['matrix']['total']['tax_amount']);
    }

    #[Test]
    public function 家事按分済み取引は事業部分だけを経費マトリクスに集計する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '消費税サマリ按分テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $fiscalYear->registerTransaction([
            'date' => '2025-05-10',
            'description' => '按分経費',
        ], [
            [
                'sub_account_id' => $unit->getAccountByName('消耗品費')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 10000,
                'business_ratio' => 60,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $unit->getAccountByName('現金')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => 10000,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $user, new TransactionRegistrar);

        $matrix = $fiscalYear->calculateConsumptionTaxSummary()['expenses']['matrix'];

        $this->assertSame(6000, $matrix['standard_rate']['gross_amount']);
        $this->assertSame(546, $matrix['standard_rate']['tax_amount']);
        $this->assertSame(6000, $matrix['total']['gross_amount']);
        $this->assertSame(546, $matrix['total']['tax_amount']);
    }

    /**
     * @param  array<string, mixed>  $matrix
     * @return array<string, mixed>
     */
    private function findMatrixRow(
        array $matrix,
        string $amountClass,
        string $invoiceClass,
        ?string $rulePeriod = null,
        ?string $invoiceReason = null,
        ?string $deductionReason = null,
    ): array {
        /** @var array<string, mixed>|null $row */
        $row = collect($matrix['rows'])->first(function (array $row) use ($amountClass, $invoiceClass, $rulePeriod, $invoiceReason, $deductionReason): bool {
            if ($row['amount_class'] !== $amountClass) {
                return false;
            }

            if ($row['invoice_class'] !== $invoiceClass) {
                return false;
            }

            if ($row['rule_period'] !== $rulePeriod) {
                return false;
            }

            if ($invoiceReason !== null && $row['invoice_reason'] !== $invoiceReason) {
                return false;
            }

            if ($deductionReason !== null && $row['deduction_reason'] !== $deductionReason) {
                return false;
            }

            return true;
        });

        $this->assertNotNull($row, sprintf(
            'Matrix row not found: amount_class=%s invoice_class=%s rule_period=%s invoice_reason=%s deduction_reason=%s',
            $amountClass,
            $invoiceClass,
            $rulePeriod ?? 'null',
            $invoiceReason ?? 'null',
            $deductionReason ?? 'null',
        ));

        return $row;
    }

    private function registerRevenue(
        $fiscalYear,
        int $grossAmount,
        string $description,
        User $actor,
        string $taxType = JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
    ) {
        return $fiscalYear->registerTransaction([
            'date' => '2025-01-10',
            'description' => $description,
        ], [
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('現金')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('売上高')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $grossAmount,
                'tax_type' => $taxType,
            ],
        ], $actor, new TransactionRegistrar);
    }

    private function registerPurchase(
        $fiscalYear,
        int $grossAmount,
        string $description,
        User $actor,
        string $taxType = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        string $date = '2025-02-10',
        ?int $counterpartyId = null,
    ) {
        return $fiscalYear->registerTransaction([
            'date' => $date,
            'description' => $description,
            'counterparty_id' => $counterpartyId,
        ], [
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('仕入金額')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $grossAmount,
                'tax_type' => $taxType,
            ],
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('現金')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $actor, new TransactionRegistrar);
    }

    private function registerExpense(
        $fiscalYear,
        int $grossAmount,
        string $description,
        User $actor,
        string $taxType = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        string $date = '2025-03-10',
        ?int $counterpartyId = null,
    ) {
        return $fiscalYear->registerTransaction([
            'date' => $date,
            'description' => $description,
            'counterparty_id' => $counterpartyId,
        ], [
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('消耗品費')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $grossAmount,
                'tax_type' => $taxType,
            ],
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('現金')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $actor, new TransactionRegistrar);
    }

    private function registerOpeningInventoryAdjustment($fiscalYear, int $amount, User $actor): void
    {
        $fiscalYear->registerTransaction([
            'date' => '2025-12-31',
            'description' => '期首棚卸',
        ], [
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('期首商品（棚卸高）')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $amount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('棚卸資産')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $amount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $actor, new TransactionRegistrar);
    }

    private function registerClosingInventoryAdjustment($fiscalYear, int $amount, User $actor): void
    {
        $fiscalYear->registerTransaction([
            'date' => '2025-12-31',
            'description' => '期末棚卸',
        ], [
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('棚卸資産')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $amount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('期末商品（棚卸高）')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $amount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $actor, new TransactionRegistrar);
    }

    private function registerFixedAsset($fiscalYear, User $actor, ?string $acquisitionDate = null): void
    {
        app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear,
            $fiscalYear->businessUnit->getAccountByName('車両運搬具')->subAccounts()->firstOrFail(),
            $fiscalYear->businessUnit->getAccountByName('その他の預金')->subAccounts()->firstOrFail(),
            [
                'name' => '営業車',
                'asset_category' => '新車-普通車',
                'acquisition_date' => $acquisitionDate ?? '2025-04-10',
                'taxable_amount' => 100000,
                'tax_amount' => 10000,
                'useful_life' => 60,
                'depreciation_method' => 'straight_line',
            ],
            [
                'date' => $acquisitionDate ?? '2025-04-10',
                'description' => '営業車を購入',
            ],
            actor: $actor,
        );
    }
}
