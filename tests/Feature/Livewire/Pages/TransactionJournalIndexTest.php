<?php

namespace Tests\Feature\Livewire\Pages;

use App\Livewire\Pages\TransactionJournalIndex;
use App\Models\FixedAsset;
use App\Models\User;
use App\Services\DepreciationService;
use App\Setup\Initializers\GeneralBusinessInitializer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TransactionJournalIndexTest extends TestCase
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
    public function 固定資産由来の取引には固定資産管理へのツールチップを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);
        $fiscalYear = $unit->currentFiscalYear;

        $assetSubAccount = $unit->getSubAccountByName('機械装置', '機械装置');
        $paymentSubAccount = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        app(DepreciationService::class)->registerFixedAsset(
            $fiscalYear,
            $assetSubAccount,
            $paymentSubAccount,
            [
                'name' => '一覧表示ロックテスト資産',
                'asset_category' => 'machinery',
                'acquisition_date' => '2025-01-01',
                'taxable_amount' => 120_000,
                'tax_amount' => 0,
                'depreciation_method' => FixedAsset::DEPRECIATION_METHOD_STRAIGHT_LINE,
                'useful_life' => 60,
            ],
            ['date' => '2025-01-01', 'description' => '一覧表示ロックテスト資産の取得'],
            actor: $user,
        );

        Livewire::actingAs($user)
            ->test(TransactionJournalIndex::class)
            ->assertSee('一覧表示ロックテスト資産の取得')
            ->assertSee(__('transactions.index.actions.edit_via_fixed_assets'))
            ->assertSeeHtml('aria-label="'.e(__('transactions.index.actions.edit_via_fixed_assets')).'"');
    }
}
