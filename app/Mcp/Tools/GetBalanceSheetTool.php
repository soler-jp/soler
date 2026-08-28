<?php

namespace App\Mcp\Tools;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Mcp\Tools\Concerns\InteractsWithFiscalYears;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Attributes\Description;
use Laravel\Mcp\Server\Attributes\Name;
use Laravel\Mcp\Server\Tool;

#[Name('get_balance_sheet')]
#[Description('指定した年度の貸借対照表(資産・負債・資本の残高と勘定科目別内訳)を返す。記帳済みデータの照会のみを行い、税務上の適否判断は提供しない。')]
class GetBalanceSheetTool extends Tool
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

        $summary = $fiscalYear->calculateBalanceSummary();

        $payload = [
            'fiscal_year' => $this->fiscalYearSummary($fiscalYear),
            'totals' => [
                'asset' => $summary['asset']['total_balance'],
                'liability' => $summary['liability']['total_balance'],
                'equity' => $summary['equity']['total_balance'],
            ],
            'sections' => [
                'asset' => $this->normalizeSection($summary['asset']),
                'liability' => $this->normalizeSection($summary['liability']),
                'equity' => $this->normalizeSection($summary['equity']),
            ],
            // TODO: 利用者向け文言は lang/ja 配下への移行を検討する。
            // TODO: AI クライアント向けに bool ベースの構造化メタ情報を並置する。
            'notes' => [
                '金額はすべて税込・日本円です。',
                '記帳済みの有効な仕訳と期首残高のみの集計であり、未記帳の取引や決算整理は反映されていません。',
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
     * @param  array{total_balance: int, accounts: array<int, array<string, mixed>>}  $section
     * @return array{
     *     total_balance: int,
     *     accounts: array<int, array{
     *         account: string,
     *         balance: int,
     *         sub_accounts: array<int, array{sub_account: string, balance: int}>
     *     }>
     * }
     */
    private function normalizeSection(array $section): array
    {
        return [
            'total_balance' => $section['total_balance'],
            'accounts' => collect($section['accounts'])
                ->map(fn (array $account): array => [
                    'account' => $account['account_name'],
                    'balance' => $account['balance'],
                    'sub_accounts' => collect($account['sub_accounts'])
                        ->map(fn (array $subAccount): array => [
                            'sub_account' => $subAccount['sub_account_name'],
                            'balance' => $subAccount['balance'],
                        ])
                        ->sortBy('sub_account')
                        ->values()
                        ->all(),
                ])
                ->sort(function (array $left, array $right): int {
                    $balanceComparison = abs($right['balance']) <=> abs($left['balance']);

                    if ($balanceComparison !== 0) {
                        return $balanceComparison;
                    }

                    return strcmp($left['account'], $right['account']);
                })
                ->values()
                ->all(),
        ];
    }
}
