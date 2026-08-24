<?php

namespace Tests\Feature\Livewire\Pages;

use App\Livewire\Pages\ConsumptionTaxSummaryIndex;
use App\Models\User;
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
