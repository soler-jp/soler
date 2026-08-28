<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\SolerServer;
use App\Mcp\Tools\GetBalanceSheetTool;
use App\Models\BusinessUnit;
use App\Models\McpAccessToken;
use App\Models\User;
use App\Services\TransactionRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GetBalanceSheetToolTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BusinessUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->unit = $this->user->createBusinessUnitWithDefaults(['name' => 'MCP貸借テスト事業']);
        $fiscalYear = $this->unit->createFiscalYear(2025, $this->user);

        $cash = $this->unit->getSubAccountByName('現金', '現金');
        $loan = $this->unit->getSubAccountByName('借入金', '借入金');
        $ownerLoan = $this->unit->getSubAccountByName('事業主借', '事業主借');
        $ownerDraw = $this->unit->getSubAccountByName('事業主貸', '事業主貸');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-04-10',
            'description' => '元入れ',
        ], [
            ['sub_account_id' => $cash->id, 'type' => 'debit', 'gross_amount' => 10000],
            ['sub_account_id' => $ownerLoan->id, 'type' => 'credit', 'gross_amount' => 10000],
        ], $this->user);

        $registrar->register($fiscalYear, [
            'date' => '2025-05-20',
            'description' => '借入',
        ], [
            ['sub_account_id' => $cash->id, 'type' => 'debit', 'gross_amount' => 4000],
            ['sub_account_id' => $loan->id, 'type' => 'credit', 'gross_amount' => 4000],
        ], $this->user);

        $registrar->register($fiscalYear, [
            'date' => '2025-06-01',
            'description' => '事業主貸の計上',
        ], [
            ['sub_account_id' => $ownerDraw->id, 'type' => 'debit', 'gross_amount' => 1500],
            ['sub_account_id' => $cash->id, 'type' => 'credit', 'gross_amount' => 1500],
        ], $this->user);
    }

    protected function tearDown(): void
    {
        request()->attributes->remove(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE);

        parent::tearDown();
    }

    #[Test]
    public function 貸借対照表ツールが合計と科目別内訳を返す(): void
    {
        $this->bindCurrentToken([2025]);

        $response = SolerServer::actingAs($this->user)->tool(GetBalanceSheetTool::class, [
            'year' => 2025,
        ]);

        $response->assertOk()
            ->assertStructuredContent(fn ($json) => $json
                ->where('totals.asset', 12500)
                ->where('totals.liability', 4000)
                ->where('totals.equity', 8500)
                ->where('sections.asset.total_balance', 12500)
                ->where('sections.asset.accounts.0.account', '現金')
                ->where('sections.asset.accounts.0.balance', 12500)
                ->where('sections.asset.accounts.0.sub_accounts.0.sub_account', '現金')
                ->where('sections.asset.accounts.0.sub_accounts.0.balance', 12500)
                ->where('sections.liability.accounts.0.account', '借入金')
                ->where('sections.liability.accounts.0.balance', 4000)
                ->where('sections.equity.accounts.0.account', '事業主借')
                ->where('sections.equity.accounts.0.balance', 10000)
                ->where('sections.equity.accounts.1.account', '事業主貸')
                ->where('sections.equity.accounts.1.balance', -1500)
                ->etc());
    }

    #[Test]
    public function 貸借対照表ツールは年度を省略すると既定の年度を返す(): void
    {
        $this->bindCurrentToken([2025]);

        $response = SolerServer::actingAs($this->user)->tool(GetBalanceSheetTool::class, []);

        $response->assertOk()
            ->assertStructuredContent(fn ($json) => $json
                ->where('fiscal_year.year', 2025)
                ->etc());
    }

    #[Test]
    public function トークン発行後に選択中の事業体が変わってもトークン側の事業体を使う(): void
    {
        $this->bindCurrentToken([2025]);
        $otherUnit = $this->user->createBusinessUnitWithDefaults(['name' => '別の事業体']);
        $otherUnit->createFiscalYear(2025, $this->user);

        $response = SolerServer::actingAs($this->user->fresh())->tool(GetBalanceSheetTool::class, []);

        $response->assertOk()
            ->assertStructuredContent(fn ($json) => $json
                ->where('fiscal_year.year', 2025)
                ->where('totals.asset', 12500)
                ->where('totals.liability', 4000)
                ->where('totals.equity', 8500)
                ->etc());
    }

    #[Test]
    public function 存在しない年度を指定するとエラーを返す(): void
    {
        $this->bindCurrentToken([2025]);

        $response = SolerServer::actingAs($this->user)->tool(GetBalanceSheetTool::class, [
            'year' => 2024,
        ]);

        $response->assertHasErrors(['指定された年度が見つかりません。']);
    }

    #[Test]
    public function トークンの期間スコープ外の年度はエラーを返す(): void
    {
        $this->bindCurrentToken([2024]);

        $response = SolerServer::actingAs($this->user)->tool(GetBalanceSheetTool::class, [
            'year' => 2025,
        ]);

        $response->assertHasErrors([
            'この年度はアクセストークンの参照範囲外です。参照範囲は事業主がトークン発行時に設定しています。',
        ]);
    }

    #[Test]
    public function 不正な年度形式はわかりやすいエラーを返す(): void
    {
        $this->bindCurrentToken([2025]);

        $response = SolerServer::actingAs($this->user)->tool(GetBalanceSheetTool::class, [
            'year' => '2025年',
        ]);

        $response->assertHasErrors([
            '年度は西暦の整数で指定してください。例: 2026',
        ]);
    }

    #[Test]
    public function 範囲外の年度はわかりやすいエラーを返す(): void
    {
        $this->bindCurrentToken([2025]);

        $tooOldResponse = SolerServer::actingAs($this->user)->tool(GetBalanceSheetTool::class, [
            'year' => 1999,
        ]);

        $tooOldResponse->assertHasErrors([
            '年度は2000年以降の西暦で指定してください。',
        ]);

        $tooFutureResponse = SolerServer::actingAs($this->user)->tool(GetBalanceSheetTool::class, [
            'year' => 2101,
        ]);

        $tooFutureResponse->assertHasErrors([
            '年度は2100年以前の西暦で指定してください。',
        ]);
    }

    private function bindCurrentToken(?array $scopeYears): void
    {
        $token = McpAccessToken::issue($this->user, $this->unit, 'テスト用', $scopeYears, now()->addDay())['token'];

        request()->attributes->set(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE, $token);
    }
}
