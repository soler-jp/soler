<?php

namespace Tests\Feature\Livewire\Pages;

use App\Livewire\Pages\ConsumptionTaxSummaryIndex;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\User;
use App\Services\TransactionRegistrar;
use App\Setup\Initializers\GeneralBusinessInitializer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ConsumptionTaxSummaryIndexTest extends TestCase
{
    use RefreshDatabase;

    protected function initializeUnit(User $user, int $year = 2026, bool $isTaxable = true)
    {
        return (new GeneralBusinessInitializer)->initialize($user, [
            'name' => 'テスト事業体',
            'type' => 'general',
            'year' => $year,
            'is_taxable' => $isTaxable,
            'is_tax_exclusive' => false,
            'cash_balance' => null,
            'bank_accounts' => [],
            'fixed_assets' => [],
            'recurring_templates' => [],
        ]);
    }

    private function registerRevenue(
        FiscalYear $fiscalYear,
        int $grossAmount,
        string $description,
        User $actor,
        string $taxType = JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
    ) {
        return $fiscalYear->registerTransaction([
            'date' => $fiscalYear->start_date->format('Y-m-d'),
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
        FiscalYear $fiscalYear,
        int $grossAmount,
        string $description,
        User $actor,
        string $taxType = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        string $date = '2026-02-10',
    ) {
        return $fiscalYear->registerTransaction([
            'date' => $date,
            'description' => $description,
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
        FiscalYear $fiscalYear,
        int $grossAmount,
        string $description,
        User $actor,
        string $taxType = JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        string $date = '2026-03-10',
    ) {
        return $fiscalYear->registerTransaction([
            'date' => $date,
            'description' => $description,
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

    #[Test]
    public function 消費税集計ページが表示される(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user);

        $this->actingAs($user);

        $this->get(route('consumption-tax-summary.index'))
            ->assertOk()
            ->assertSee(__('consumption_tax_summary.title'))
            ->assertSeeLivewire(ConsumptionTaxSummaryIndex::class);
    }

    #[Test]
    public function 申告転記用と内訳の両セクションが表示される(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->assertSeeInOrder([
                __('consumption_tax_summary.sections.declare'),
                __('consumption_tax_summary.payment.heading'),
                __('consumption_tax_summary.input_tax.heading'),
                __('consumption_tax_summary.sections.breakdown'),
                __('consumption_tax_summary.sales_breakdown.heading'),
                __('consumption_tax_summary.input_breakdown.purchase_heading'),
                __('consumption_tax_summary.input_breakdown.expense_heading'),
                __('consumption_tax_summary.input_breakdown.fixed_asset_heading'),
            ]);
    }

    #[Test]
    public function 免税事業者ではシミュレーション表示の注意が出る(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user, isTaxable: false);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->assertSee(__('consumption_tax_summary.status.simulation_exempt'));
    }

    #[Test]
    public function 売上10パーセント行のドリルダウンで該当取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上A', $user);
        $this->registerRevenue($fiscalYear, 22000, '10パーセント売上B', $user);
        $this->registerRevenue($fiscalYear, 10800, '8パーセント売上', $user, JournalEntry::TAX_TYPE_TAXABLE_SALES_8);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'sales',
                'tax_type' => [
                    JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_SALES_10,
                ],
            ])
            ->assertSee('10パーセント売上A')
            ->assertSee('10パーセント売上B')
            ->assertDontSee('8パーセント売上')
            ->call('closeDrilldown')
            ->assertDontSee('10パーセント売上A');
    }

    #[Test]
    public function 売上8パーセント行のドリルダウンで該当取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 10800, '8パーセント売上', $user, JournalEntry::TAX_TYPE_TAXABLE_SALES_8);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'sales',
                'tax_type' => [JournalEntry::TAX_TYPE_TAXABLE_SALES_8],
            ])
            ->assertSee('8パーセント売上')
            ->assertDontSee('10パーセント売上');
    }

    #[Test]
    public function 免税取引の売上ドリルダウンで該当取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 7000, '免税取引売上', $user, JournalEntry::TAX_TYPE_ZERO_RATED);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'sales',
                'tax_type' => [JournalEntry::TAX_TYPE_ZERO_RATED],
            ])
            ->assertSee('免税取引売上')
            ->assertDontSee('10パーセント売上');
    }

    #[Test]
    public function 非課税取引の売上ドリルダウンで該当取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 5000, '非課税売上', $user, JournalEntry::TAX_TYPE_EXEMPT);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'sales',
                'tax_type' => [JournalEntry::TAX_TYPE_EXEMPT],
            ])
            ->assertSee('非課税売上')
            ->assertDontSee('10パーセント売上');
    }

    #[Test]
    public function 不課税取引の売上ドリルダウンは_tax_type_null_も含める(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerRevenue($fiscalYear, 11000, '10パーセント売上', $user);
        $this->registerRevenue($fiscalYear, 3000, '不課税売上', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);

        $nullTx = $this->registerRevenue($fiscalYear, 5000, 'tax_type_null売上', $user, JournalEntry::TAX_TYPE_OUT_OF_SCOPE);
        // 集計側は tax_type=null と out_of_scope を同じバケットに載せている。
        // Livewire 経由では null を tax_type にセットできないため、直接 null 化して再現する。
        $nullTx->journalEntries()
            ->whereHas('subAccount.account', fn ($q) => $q->where('type', Account::TYPE_REVENUE))
            ->first()
            ->forceFill(['tax_type' => null])
            ->save();

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'sales',
                'tax_type' => [JournalEntry::TAX_TYPE_OUT_OF_SCOPE, null],
            ])
            ->assertSee('不課税売上')
            ->assertSee('tax_type_null売上')
            ->assertDontSee('10パーセント売上');
    }

    #[Test]
    public function 仕入10パーセント行のドリルダウンで該当取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerPurchase($fiscalYear, 5500, '10パーセント仕入A', $user);
        $this->registerPurchase($fiscalYear, 11000, '10パーセント仕入B', $user);
        $this->registerPurchase($fiscalYear, 1080, '8パーセント仕入', $user, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'purchases',
                'tax_type' => [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ],
            ])
            ->assertSee('10パーセント仕入A')
            ->assertSee('10パーセント仕入B')
            ->assertDontSee('8パーセント仕入');
    }

    #[Test]
    public function 仕入マトリクス行のドリルダウンで該当条件の取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerPurchase($fiscalYear, 9900, '少額特例仕入', $user, date: '2026-04-10');
        $this->registerPurchase($fiscalYear, 11000, '通常仕入', $user, date: '2026-04-11');
        $this->registerPurchase($fiscalYear, 1080, '8パーセント仕入', $user, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8, date: '2026-04-12');

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'purchases',
                'tax_type' => [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ],
                'amount_class' => ['below_ten_thousand_yen'],
                'invoice_class' => ['not_applicable'],
                'deduction_reason' => ['small_purchase_special'],
            ])
            ->assertSee('少額特例仕入')
            ->assertSee('仕入 10% 1万円未満 - 少額特例 の内訳')
            ->assertDontSee('通常仕入')
            ->assertDontSee('8パーセント仕入');
    }

    #[Test]
    public function 経費10パーセント行のドリルダウンで該当取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerExpense($fiscalYear, 3300, '10パーセント経費A', $user);
        $this->registerExpense($fiscalYear, 5500, '10パーセント経費B', $user);
        $this->registerExpense($fiscalYear, 1080, '8パーセント経費', $user, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'expenses',
                'tax_type' => [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ],
            ])
            ->assertSee('10パーセント経費A')
            ->assertSee('10パーセント経費B')
            ->assertDontSee('8パーセント経費');
    }

    #[Test]
    public function 経費マトリクス行のドリルダウンで該当条件の取引だけが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $this->registerExpense($fiscalYear, 9900, '少額特例経費', $user, date: '2026-04-10');
        $this->registerExpense($fiscalYear, 11000, '通常経費', $user, date: '2026-04-11');
        $this->registerExpense($fiscalYear, 1080, '8パーセント経費', $user, JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_8, date: '2026-04-12');

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', [
                'scope' => 'expenses',
                'tax_type' => [
                    JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
                    JournalEntry::TAX_TYPE_DEEMED_TAXABLE_PURCHASES_10,
                ],
                'amount_class' => ['below_ten_thousand_yen'],
                'invoice_class' => ['not_applicable'],
                'deduction_reason' => ['small_purchase_special'],
            ])
            ->assertSee('少額特例経費')
            ->assertSee('経費 10% 1万円未満 - 少額特例 の内訳')
            ->assertDontSee('通常経費')
            ->assertDontSee('8パーセント経費');
    }

    #[Test]
    public function 不正な_scope_のドリルダウンは無視される(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user);

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->call('openDrilldown', ['scope' => 'unknown'])
            ->assertSet('drilldownDescriptor', null);
    }

    #[Test]
    public function 事業年度が未選択なら案内メッセージを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '未選択テスト']);
        // 意図的に fiscalYear を作らない
        $unit->fresh();

        Livewire::actingAs($user)
            ->test(ConsumptionTaxSummaryIndex::class)
            ->assertSee(__('consumption_tax_summary.no_summary'));
    }
}
