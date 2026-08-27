<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\Concerns\InteractsWithFiscalYears;
use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Request;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class InteractsWithFiscalYearsTest extends TestCase
{
    use RefreshDatabase;

    protected function tearDown(): void
    {
        // TODO: request attribute の副作用が将来のテストへ漏れないよう、
        // 必要になったら request 自体のリフレッシュを明示する。
        request()->attributes->remove(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE);

        parent::tearDown();
    }

    #[Test]
    public function 選択中の事業体を優先して解決する(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $firstUnit = $user->createBusinessUnitWithDefaults(['name' => '第一事業体']);
        $secondUnit = $user->createBusinessUnitWithDefaults(['name' => '第二事業体']);

        $this->actingAs($user);

        $resolved = $helper->resolveBusinessUnitPublic(new Request);

        $this->assertTrue($resolved?->is($secondUnit));
        $this->assertFalse($resolved?->is($firstUnit));
    }

    #[Test]
    public function 選択中の事業体がない場合は解決しない(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => '所属事業体']);
        $user->forceFill(['current_business_unit_id' => null])->save();

        $this->actingAs($user);

        $resolved = $helper->resolveBusinessUnitPublic(new Request);

        $this->assertNull($resolved);
    }

    #[Test]
    public function 年度指定があればその年度を解決する(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '年度解決事業体']);
        $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);

        $resolved = $helper->resolveFiscalYearPublic($unit, 2025);

        $this->assertTrue($resolved?->is($fiscalYear2025));
    }

    #[Test]
    public function 年度省略時は現在の年度を優先して解決する(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '現在年度事業体']);
        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $unit->createFiscalYear(2025, $user);
        $unit->setCurrentFiscalYear($fiscalYear2024, $user);

        $resolved = $helper->resolveFiscalYearPublic($unit->fresh(), null);

        $this->assertTrue($resolved?->is($fiscalYear2024));
    }

    #[Test]
    public function トークンの年度スコープ外を判定できる(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'スコープ事業体']);
        $fiscalYear2024 = $unit->createFiscalYear(2024, $user);
        $fiscalYear2025 = $unit->createFiscalYear(2025, $user);
        $token = McpAccessToken::issue($user, '2024のみ', [2024], now()->addDay())['token'];

        request()->attributes->set(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE, $token);

        $this->assertFalse($helper->isOutsideTokenScopePublic($fiscalYear2024));
        $this->assertTrue($helper->isOutsideTokenScopePublic($fiscalYear2025));
    }

    #[Test]
    public function トークンがない場合はスコープ外として扱う(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '未認証スコープ事業体']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->assertTrue($helper->isOutsideTokenScopePublic($fiscalYear));
    }

    #[Test]
    public function 年度サマリーを配列へ整形できる(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'サマリー事業体']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->assertSame([
            'year' => 2025,
            'start_date' => '2025-01-01',
            'end_date' => '2025-12-31',
            'is_closed' => false,
        ], $helper->fiscalYearSummaryPublic($fiscalYear));
    }
}

class InteractsWithFiscalYearsTestHelper
{
    use InteractsWithFiscalYears;

    public function resolveBusinessUnitPublic(Request $request): ?BusinessUnit
    {
        return $this->resolveBusinessUnit($request);
    }

    public function resolveFiscalYearPublic(BusinessUnit $businessUnit, ?int $year): ?FiscalYear
    {
        return $this->resolveFiscalYear($businessUnit, $year);
    }

    public function isOutsideTokenScopePublic(FiscalYear $fiscalYear): bool
    {
        return $this->isOutsideTokenScope($fiscalYear);
    }

    /**
     * @return array{year: int, start_date: string, end_date: string, is_closed: bool}
     */
    public function fiscalYearSummaryPublic(FiscalYear $fiscalYear): array
    {
        return $this->fiscalYearSummary($fiscalYear);
    }
}
