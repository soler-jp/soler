<?php

namespace Tests\Feature;

use App\Livewire\Pages\FiscalYearIndex;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FiscalYearPageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 年度管理ページで年度一覧と操作導線を表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '年度管理テスト事業']);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $fiscalYear2025->update([
            'is_taxable' => true,
            'is_tax_exclusive' => false,
        ]);
        $fiscalYear2025->close($user);

        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $unit->activateFiscalYear($fiscalYear2024, $user);

        $response = $this->actingAs($user)->get(route('fiscal-years.index'));

        $response->assertOk();
        $response->assertSeeLivewire(FiscalYearIndex::class);
        $response->assertSee('年度管理');
        $response->assertSee('2025年度');
        $response->assertSee('2024年度');
        $response->assertSee(__('fiscal_years.actions.view'));
        $response->assertSee(__('fiscal_years.actions.close_year', ['year' => 2024]));
        $response->assertSee(__('fiscal_years.actions.open_closing'));
        $response->assertSee(__('fiscal_years.actions.preview_rollover', ['year' => 2026]));
    }

    #[Test]
    public function 現在の年度以外は締めボタンを表示しない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '締めボタン制限テスト事業']);

        // 未締めの過去年度と、未締めの現在年度を用意する
        $pastFiscalYear = $unit->createFiscalYear(2024, $user);
        $currentFiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->activateFiscalYear($currentFiscalYear, $user);

        $response = $this->actingAs($user)->get(route('fiscal-years.index'));

        $response->assertOk();
        // 現在年度 (2025) には両方のボタンが出る
        $response->assertSee(__('fiscal_years.actions.open_closing'));
        // 現在年度用の締めボタンは 1 回だけ表示される
        $this->assertSame(
            1,
            substr_count($response->getContent(), __('fiscal_years.actions.close_year', ['year' => 2025])),
            '「この年度の会計を確定する」ボタンは現在年度に対してのみ表示されること',
        );
    }
}
