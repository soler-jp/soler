<?php

namespace Tests\Feature\Mcp;

use App\Mcp\Servers\SolerServer;
use App\Mcp\Tools\GetProfitLossTool;
use App\Models\BusinessUnit;
use App\Models\McpAccessToken;
use App\Models\User;
use App\Services\TransactionRegistrar;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class GetProfitLossToolTest extends TestCase
{
    use RefreshDatabase;

    private User $user;

    private BusinessUnit $unit;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::factory()->create();
        $this->unit = $this->user->createBusinessUnitWithDefaults(['name' => 'MCP損益テスト事業']);
        $fiscalYear = $this->unit->createFiscalYear(2025, $this->user);

        $cash = $this->unit->getSubAccountByName('現金', '現金');
        $sales = $this->unit->getSubAccountByName('売上高', '売上高');
        $supplies = $this->unit->getSubAccountByName('消耗品費', '消耗品費');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-04-10',
            'description' => 'ウェブ制作売上',
        ], [
            ['sub_account_id' => $sales->id, 'type' => 'credit', 'net_amount' => 10000],
            ['sub_account_id' => $cash->id, 'type' => 'debit', 'net_amount' => 10000],
        ], $this->user);

        $registrar->register($fiscalYear, [
            'date' => '2025-05-20',
            'description' => 'プリンター用紙の購入',
        ], [
            ['sub_account_id' => $supplies->id, 'type' => 'debit', 'net_amount' => 3000],
            ['sub_account_id' => $cash->id, 'type' => 'credit', 'net_amount' => 3000],
        ], $this->user);
    }

    protected function tearDown(): void
    {
        request()->attributes->remove(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE);

        parent::tearDown();
    }

    #[Test]
    public function 損益ツールが合計と月別と科目別内訳を返す(): void
    {
        $this->bindCurrentToken([2025]);

        $response = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, [
            'year' => 2025,
        ]);

        $response->assertOk()
            ->assertStructuredContent(fn ($json) => $json
                ->where('totals.revenue', 10000)
                ->where('totals.expense', 3000)
                ->where('totals.profit', 7000)
                ->where('monthly.0.year_month', '2025-04')
                ->where('monthly.0.revenue', 10000)
                ->where('monthly.1.year_month', '2025-05')
                ->where('monthly.1.expense', 3000)
                ->where('by_account.revenue.0.account', '売上高')
                ->where('by_account.revenue.0.amount', 10000)
                ->where('by_account.expense.0.account', '消耗品費')
                ->where('by_account.expense.0.amount', 3000)
                ->etc());
    }

    #[Test]
    public function 損益ツールは年度を省略すると既定の年度を返す(): void
    {
        $this->bindCurrentToken([2025]);

        $response = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, []);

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

        $response = SolerServer::actingAs($this->user->fresh())->tool(GetProfitLossTool::class, []);

        $response->assertOk()
            ->assertStructuredContent(fn ($json) => $json
                ->where('fiscal_year.year', 2025)
                ->where('totals.revenue', 10000)
                ->where('totals.expense', 3000)
                ->etc());
    }

    #[Test]
    public function 存在しない年度を指定するとエラーを返す(): void
    {
        $this->bindCurrentToken([2025]);

        $response = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, [
            'year' => 2024,
        ]);

        $response->assertHasErrors(['指定された年度が見つかりません。']);
    }

    #[Test]
    public function 同額の勘定科目は名前順で安定して返す(): void
    {
        $this->bindCurrentToken([2025]);
        $fiscalYear = $this->unit->fiscalYears()->where('year', 2025)->firstOrFail();
        $cash = $this->unit->getSubAccountByName('現金', '現金');
        $communication = $this->unit->getSubAccountByName('通信費', '通信費');

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2025-06-01',
            'description' => '通信回線の支払い',
        ], [
            ['sub_account_id' => $communication->id, 'type' => 'debit', 'net_amount' => 3000],
            ['sub_account_id' => $cash->id, 'type' => 'credit', 'net_amount' => 3000],
        ], $this->user);

        $response = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, [
            'year' => 2025,
        ]);

        $response->assertOk()
            ->assertStructuredContent(fn ($json) => $json
                ->where('by_account.expense.0.account', '消耗品費')
                ->where('by_account.expense.0.amount', 3000)
                ->where('by_account.expense.1.account', '通信費')
                ->where('by_account.expense.1.amount', 3000)
                ->etc());
    }

    #[Test]
    public function トークンの期間スコープ外の年度はエラーを返す(): void
    {
        $this->bindCurrentToken([2024]);

        $response = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, [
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

        $response = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, [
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

        $tooOldResponse = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, [
            'year' => 1999,
        ]);

        $tooOldResponse->assertHasErrors([
            '年度は2000年以降の西暦で指定してください。',
        ]);

        $tooFutureResponse = SolerServer::actingAs($this->user)->tool(GetProfitLossTool::class, [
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
