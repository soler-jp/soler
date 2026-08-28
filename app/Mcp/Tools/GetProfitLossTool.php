<?php

namespace App\Mcp\Tools;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Mcp\Tools\Concerns\InteractsWithFiscalYears;
use App\Models\Account;
use App\Models\FiscalYear;
use App\Services\FiscalYearAccountBreakdownCalculator;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('get_profit_loss')]
#[Description('指定した年度の損益(売上・経費の合計、月別推移、勘定科目別内訳)を返す。記帳済みデータの照会のみを行い、税務上の適否判断は提供しない。')]
class GetProfitLossTool extends Tool
{
    use AuthorizesBusinessUnitAccess;
    use InteractsWithFiscalYears;

    public function handle(Request $request): Response|ResponseFactory
    {
        $validated = $request->validate([
            'year' => ['nullable', 'integer', 'min:2000', 'max:2100'],
        ], [
            'year.integer' => '年度は西暦の整数で指定してください。例: 2026',
            'year.min' => '年度は2000年以降の西暦で指定してください。',
            'year.max' => '年度は2100年以前の西暦で指定してください。',
        ]);

        $businessUnit = $this->resolveBusinessUnit($request);
        $actor = $this->resolveActor($request);

        $fiscalYear = $this->resolveFiscalYear($businessUnit, $validated['year'] ?? null);

        if ($fiscalYear === null) {
            return Response::error('指定された年度が見つかりません。');
        }

        if ($this->isOutsideTokenScope($request, $fiscalYear)) {
            return Response::error('この年度はアクセストークンの参照範囲外です。参照範囲は事業主がトークン発行時に設定しています。');
        }

        $this->authorizeBusinessUnitAccess(
            $fiscalYear,
            $actor,
        );

        $totals = $fiscalYear->calculateSummary()['actual'];
        $accountBreakdown = app(FiscalYearAccountBreakdownCalculator::class)->calculate(
            $fiscalYear,
            $actor,
        );

        $payload = [
            'fiscal_year' => $this->fiscalYearSummary($fiscalYear),
            'totals' => [
                'revenue' => $totals['total_income'],
                'expense' => $totals['total_expense'],
                'profit' => $totals['profit'],
            ],
            // TODO: 月次推移の用途が広がったら、年度内の全月をゼロ埋めして返す形を要検討。
            'monthly' => $this->monthlySummaries($fiscalYear),
            'by_account' => [
                'revenue' => $this->normalizeAccountBreakdown($accountBreakdown[Account::TYPE_REVENUE]['accounts']),
                // TODO: 補助科目まで返すか、別ツールへ切り出すかを要検討。
                'expense' => $this->normalizeAccountBreakdown($accountBreakdown[Account::TYPE_EXPENSE]['accounts']),
            ],
            // TODO: structured content の契約が固まったら、損益ツールの assertion もキーパス網羅を広げる。
            // TODO: 利用者向け文言は lang/ja 配下への移行を検討する。
            // TODO: AI クライアント向けに bool ベースの構造化メタ情報を並置する。
            'notes' => [
                '金額はすべて税込・日本円です。',
                '記帳済みの有効な仕訳のみの集計であり、未記帳の取引や決算整理は反映されていません。',
                '税務上の適否判断を含みません。',
            ],
        ];

        return Response::structured($payload);
    }

    /**
     * @return array<string, JsonSchema>
     */
    public function schema(JsonSchema $schema): array
    {
        return [
            'year' => $schema->integer()
                ->description('対象年度(西暦)。省略時は現在の年度。'),
        ];
    }

    /**
     * @return array<int, array{year_month: string, revenue: int, expense: int, profit: int}>
     */
    private function monthlySummaries(FiscalYear $fiscalYear): array
    {
        $revenues = collect($fiscalYear->monthlyAccountTypeSummaries(Account::TYPE_REVENUE))
            ->keyBy('year_month');
        $expenses = collect($fiscalYear->monthlyAccountTypeSummaries(Account::TYPE_EXPENSE))
            ->keyBy('year_month');

        return $revenues->keys()
            ->merge($expenses->keys())
            ->unique()
            ->sort()
            ->values()
            ->map(function (string $yearMonth) use ($revenues, $expenses): array {
                $revenue = $revenues->get($yearMonth)['amount'] ?? 0;
                $expense = $expenses->get($yearMonth)['amount'] ?? 0;

                return [
                    'year_month' => $yearMonth,
                    'revenue' => $revenue,
                    'expense' => $expense,
                    'profit' => $revenue - $expense,
                ];
            })
            ->all();
    }

    /**
     * @return array<int, array{account: string, amount: int}>
     */
    private function normalizeAccountBreakdown(array $accounts): array
    {
        return collect($accounts)
            ->map(fn (array $account): array => [
                'account' => $account['account_name'],
                'amount' => $account['total_amount'],
            ])
            ->sort(function (array $left, array $right): int {
                $amountComparison = $right['amount'] <=> $left['amount'];

                if ($amountComparison !== 0) {
                    return $amountComparison;
                }

                return strcmp($left['account'], $right['account']);
            })
            ->values()
            ->all();
    }
}
