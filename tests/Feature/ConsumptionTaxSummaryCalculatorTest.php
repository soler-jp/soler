<?php

namespace Tests\Feature;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\DepreciationService;
use App\Services\TransactionRegistrar;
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

    private function registerPurchase($fiscalYear, int $grossAmount, string $description, User $actor)
    {
        return $fiscalYear->registerTransaction([
            'date' => '2025-02-10',
            'description' => $description,
        ], [
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('仕入金額')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('現金')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $actor, new TransactionRegistrar);
    }

    private function registerExpense($fiscalYear, int $grossAmount, string $description, User $actor)
    {
        return $fiscalYear->registerTransaction([
            'date' => '2025-03-10',
            'description' => $description,
        ], [
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('消耗品費')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $fiscalYear->businessUnit->getAccountByName('現金')->subAccounts()->firstOrFail()->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $grossAmount,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $actor, new TransactionRegistrar);
    }

    private function registerFixedAsset($fiscalYear, User $actor): void
    {
        app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear,
            $fiscalYear->businessUnit->getAccountByName('車両運搬具')->subAccounts()->firstOrFail(),
            $fiscalYear->businessUnit->getAccountByName('その他の預金')->subAccounts()->firstOrFail(),
            [
                'name' => '営業車',
                'asset_category' => '新車-普通車',
                'acquisition_date' => '2025-04-10',
                'taxable_amount' => 100000,
                'tax_amount' => 10000,
                'useful_life' => 60,
                'depreciation_method' => 'straight_line',
            ],
            [
                'date' => '2025-04-10',
                'description' => '営業車を購入',
            ],
            actor: $actor,
        );
    }
}
