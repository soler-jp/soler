<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\McpAccessToken;
use App\Models\User;
use Laravel\Mcp\Request;

/**
 * TODO: 将来 MCP 以外のレイヤでも同じ解決ロジックが重複し始めたら、
 * app/Support などへ昇格させて共通化を検討する。
 */
trait InteractsWithFiscalYears
{
    protected function resolveBusinessUnit(Request $request): ?BusinessUnit
    {
        // TODO: McpAccessToken::current() も引数で Request を受ける形に揃えるか検討する。
        $user = $request->user();

        if (! $user instanceof User) {
            return null;
        }

        return $user->selectedBusinessUnit;
    }

    protected function resolveFiscalYear(BusinessUnit $businessUnit, ?int $year): ?FiscalYear
    {
        if ($year !== null) {
            return $businessUnit->fiscalYears()
                ->where('year', $year)
                ->first();
        }

        return $businessUnit->currentFiscalYear
            ?? $businessUnit->fiscalYears()->orderByDesc('year')->first();
    }

    protected function isOutsideTokenScope(FiscalYear $fiscalYear): bool
    {
        $token = McpAccessToken::current();

        return ! $token instanceof McpAccessToken
            || ! $token->allowsYear($fiscalYear->year);
    }

    /**
     * TODO: 外部向けレスポンスの命名規約(snake_case / camelCase)を
     * 最初の実ツール追加時に揃えてから固定する。
     *
     * TODO: この戻り値を Service に渡して読み書きする箇所では、
     * actor 認可の前提として authorizeBusinessUnitAccess() 経由の
     * ガードを必ず明示する。
     *
     * @return array{year: int, start_date: string, end_date: string, is_closed: bool}
     */
    protected function fiscalYearSummary(FiscalYear $fiscalYear): array
    {
        return [
            'year' => $fiscalYear->year,
            'start_date' => $fiscalYear->start_date->toDateString(),
            'end_date' => $fiscalYear->end_date->toDateString(),
            'is_closed' => $fiscalYear->is_closed,
        ];
    }
}
