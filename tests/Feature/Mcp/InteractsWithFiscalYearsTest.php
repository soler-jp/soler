<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Tools\Concerns\InteractsWithFiscalYears;
use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Mcp\Request;
use LogicException;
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
    public function トークンに紐づく事業体を解決する(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $firstUnit = $user->createBusinessUnitWithDefaults(['name' => '第一事業体']);
        $secondUnit = $user->createBusinessUnitWithDefaults(['name' => '第二事業体']);
        $token = McpAccessToken::issue($user, $firstUnit, '第一事業体トークン', null, now()->addDay())['token'];

        $this->actingAs($user);
        request()->attributes->set(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE, $token);

        $resolved = $helper->resolveBusinessUnitPublic(new Request);

        $this->assertTrue($resolved?->is($firstUnit));
        $this->assertFalse($resolved?->is($secondUnit));
    }

    #[Test]
    public function トークンがない場合は事業体解決で例外を投げる(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => '所属事業体']);

        $this->actingAs($user);
        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('MCP access token could not be resolved.');

        $helper->resolveBusinessUnitPublic(new Request);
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
        $token = McpAccessToken::issue($user, $unit, '2024のみ', [2024], now()->addDay())['token'];

        request()->attributes->set(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE, $token);

        $this->assertFalse($helper->isOutsideTokenScopePublic(new Request, $fiscalYear2024));
        $this->assertTrue($helper->isOutsideTokenScopePublic(new Request, $fiscalYear2025));
    }

    #[Test]
    public function トークンがない場合はスコープ外として扱う(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '未認証スコープ事業体']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $this->assertTrue($helper->isOutsideTokenScopePublic(new Request, $fiscalYear));
    }

    #[Test]
    public function actorを解決できる(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $user = User::factory()->create();

        $resolved = $helper->resolveActorPublic(new FakeMcpRequest($user));

        $this->assertTrue($resolved?->is($user));
    }

    #[Test]
    public function mcp_requestとhttp_requestのユーザーが食い違う場合は例外を投げる(): void
    {
        $helper = new InteractsWithFiscalYearsTestHelper;
        $httpUser = User::factory()->create();
        $mcpUser = User::factory()->create();
        $unit = $httpUser->createBusinessUnitWithDefaults(['name' => '不整合確認事業体']);
        $token = McpAccessToken::issue($httpUser, $unit, '不整合確認トークン', [2025], now()->addDay())['token'];
        $unit->createFiscalYear(2025, $httpUser);

        request()->setUserResolver(fn (): User => $httpUser);
        request()->attributes->set(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE, $token);

        $this->expectException(LogicException::class);
        $this->expectExceptionMessage('MCP request user and HTTP request user diverged.');

        $helper->resolveBusinessUnitPublic(new FakeMcpRequest($mcpUser));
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

    public function resolveBusinessUnitPublic(Request $request): BusinessUnit
    {
        return $this->resolveBusinessUnit($request);
    }

    public function resolveActorPublic(Request $request): ?User
    {
        return $this->resolveActor($request);
    }

    public function resolveFiscalYearPublic(BusinessUnit $businessUnit, ?int $year): ?FiscalYear
    {
        return $this->resolveFiscalYear($businessUnit, $year);
    }

    public function isOutsideTokenScopePublic(Request $request, FiscalYear $fiscalYear): bool
    {
        return $this->isOutsideTokenScope($request, $fiscalYear);
    }

    /**
     * @return array{year: int, start_date: string, end_date: string, is_closed: bool}
     */
    public function fiscalYearSummaryPublic(FiscalYear $fiscalYear): array
    {
        return $this->fiscalYearSummary($fiscalYear);
    }
}

class FakeMcpRequest extends Request
{
    public function __construct(
        private readonly ?Authenticatable $authenticatedUser,
        array $arguments = [],
        ?string $sessionId = null,
        ?array $meta = null,
        ?string $uri = null,
    ) {
        parent::__construct($arguments, $sessionId, $meta, $uri);
    }

    public function user(?string $guard = null): ?Authenticatable
    {
        return $this->authenticatedUser;
    }
}
