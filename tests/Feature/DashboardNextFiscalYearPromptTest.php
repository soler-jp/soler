<?php

namespace Tests\Feature;

use App\Livewire\Dashboard\NextFiscalYearPrompt;
use App\Models\BusinessUnit;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class DashboardNextFiscalYearPromptTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        Carbon::setTestNow();

        parent::tearDown();
    }

    #[Test]
    public function アクセス年と現在の会計年度が異なり翌年度が未作成ならプロンプトを表示する(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user] = $this->createInitializedUser(2025);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeLivewire(NextFiscalYearPrompt::class)
            ->assertSee('2026年度の会計を始めますか？')
            ->assertSee('2026年度の会計を始める');
    }

    #[Test]
    public function アクセス年と現在の会計年度が同じならプロンプトを表示しない(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-06-15 10:00:00'));

        [$user] = $this->createInitializedUser(2025);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeLivewire(NextFiscalYearPrompt::class);
    }

    #[Test]
    public function 翌年度が既に作成されていればプロンプトを表示しない(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);
        $unit->createFiscalYear(2026, $user);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertDontSeeLivewire(NextFiscalYearPrompt::class);
    }

    #[Test]
    public function 課税業者を選んで開始すると翌年度を課税で作成し現在の会計年度に切り替える(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);
        $originalFiscalYearId = $unit->currentFiscalYear->id;

        Livewire::actingAs($user)
            ->test(NextFiscalYearPrompt::class, ['businessUnit' => $unit])
            ->call('openConfirmDialog')
            ->assertSet('showConfirmDialog', true)
            ->assertSet('nextYearTaxSelection', null)
            ->set('nextYearTaxSelection', 'taxable')
            ->call('start')
            ->assertRedirect(route('dashboard'));

        $unit->refresh();
        $nextFiscalYear = $unit->fiscalYears()->where('year', 2026)->first();

        $this->assertNotNull($nextFiscalYear, '2026年度が作成されていること');
        $this->assertSame($nextFiscalYear->id, $unit->current_fiscal_year_id);
        $this->assertTrue((bool) $nextFiscalYear->is_active);
        $this->assertTrue((bool) $nextFiscalYear->is_taxable);
        $this->assertNotSame($originalFiscalYearId, $unit->current_fiscal_year_id);
    }

    #[Test]
    public function 免税業者を選んで開始すると翌年度を免税で作成し現在の会計年度に切り替える(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);
        $unit->currentFiscalYear->update(['is_taxable' => true]);
        $originalFiscalYearId = $unit->currentFiscalYear->id;

        Livewire::actingAs($user)
            ->test(NextFiscalYearPrompt::class, ['businessUnit' => $unit])
            ->call('openConfirmDialog')
            ->set('nextYearTaxSelection', 'tax_exempt')
            ->call('start')
            ->assertRedirect(route('dashboard'));

        $unit->refresh();
        $nextFiscalYear = $unit->fiscalYears()->where('year', 2026)->first();

        $this->assertNotNull($nextFiscalYear, '2026年度が作成されていること');
        $this->assertSame($nextFiscalYear->id, $unit->current_fiscal_year_id);
        $this->assertTrue((bool) $nextFiscalYear->is_active);
        $this->assertFalse((bool) $nextFiscalYear->is_taxable);
        $this->assertNotSame($originalFiscalYearId, $unit->current_fiscal_year_id);
    }

    #[Test]
    public function 税区分未選択のままstartを呼ぶとエラーメッセージを表示する(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);

        Livewire::actingAs($user)
            ->test(NextFiscalYearPrompt::class, ['businessUnit' => $unit])
            ->call('openConfirmDialog')
            ->call('start')
            ->assertSet('errorMessage', '税区分を選択してください。')
            ->assertNoRedirect();

        $this->assertNull($unit->fresh()->fiscalYears()->where('year', 2026)->first());
    }

    #[Test]
    public function 免税から課税へ切り替える選択をすると届出手続の注釈を表示する(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);
        // is_taxable のデフォルトは false（免税）

        Livewire::actingAs($user)
            ->test(NextFiscalYearPrompt::class, ['businessUnit' => $unit])
            ->call('openConfirmDialog')
            ->set('nextYearTaxSelection', 'taxable')
            ->assertSee('2025年は免税事業者でした。2026年を課税事業者として登録します。')
            ->assertSee('消費税課税事業者選択届出書')
            ->assertSee('国税庁：消費税課税事業者選択届出手続')
            ->assertSeeHtml('https://www.nta.go.jp/taxes/tetsuzuki/shinsei/annai/shohi/annai/1461_01.htm')
            ->assertDontSee('選択不適用届出書');
    }

    #[Test]
    public function 課税から免税へ切り替える選択をすると届出手続の注釈を表示する(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);
        $unit->currentFiscalYear->update(['is_taxable' => true]);

        Livewire::actingAs($user)
            ->test(NextFiscalYearPrompt::class, ['businessUnit' => $unit])
            ->call('openConfirmDialog')
            ->set('nextYearTaxSelection', 'tax_exempt')
            ->assertSee('2025年は課税事業者でした。2026年を免税事業者として登録します。')
            ->assertSee('消費税課税事業者選択不適用届出書')
            ->assertSee('国税庁：消費税課税事業者選択不適用届出手続')
            ->assertSeeHtml('https://www.nta.go.jp/taxes/tetsuzuki/shinsei/annai/shohi/annai/1461_02.htm');
    }

    #[Test]
    public function 現在と同じ税区分を選択したときは注釈を表示しない(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);
        // 現在は免税、翌年も免税

        Livewire::actingAs($user)
            ->test(NextFiscalYearPrompt::class, ['businessUnit' => $unit])
            ->call('openConfirmDialog')
            ->set('nextYearTaxSelection', 'tax_exempt')
            ->assertDontSee('消費税課税事業者選択届出書')
            ->assertDontSee('国税庁');
    }

    #[Test]
    public function 翌年度がすでに存在するときにstartを呼ぶとエラーメッセージを表示する(): void
    {
        Carbon::setTestNow(Carbon::parse('2026-03-15 10:00:00'));

        [$user, $unit] = $this->createInitializedUser(2025);
        $unit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(NextFiscalYearPrompt::class, ['businessUnit' => $unit])
            ->set('nextYearTaxSelection', 'taxable')
            ->call('start')
            ->assertSet('errorMessage', '翌年度はすでに作成されています。')
            ->assertSet('showConfirmDialog', false)
            ->assertNoRedirect();
    }

    /**
     * @return array{0: User, 1: BusinessUnit}
     */
    private function createInitializedUser(int $year): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear($year, $user);
        $unit->refresh();

        return [$user, $unit];
    }
}
