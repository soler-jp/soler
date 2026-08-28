<?php

namespace App\Mcp\Tools\Concerns;

use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Http\Request as HttpRequest;
use Laravel\Mcp\Request;
use LogicException;

/**
 * TODO: 将来 MCP 以外のレイヤでも同じ解決ロジックが重複し始めたら、
 * app/Support などへ昇格させて共通化を検討する。
 */
trait InteractsWithFiscalYears
{
    protected function resolveBusinessUnit(Request $request): BusinessUnit
    {
        $token = $this->resolveCurrentToken($request);

        if (! $token instanceof McpAccessToken) {
            throw new LogicException('MCP access token could not be resolved.');
        }

        if (! $token->businessUnit instanceof BusinessUnit) {
            throw new LogicException('MCP access token business unit could not be resolved.');
        }

        return $token->businessUnit;
    }

    protected function resolveActor(Request $request): ?User
    {
        $user = $request->user();

        return $user instanceof User ? $user : null;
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

    protected function isOutsideTokenScope(Request $request, FiscalYear $fiscalYear): bool
    {
        $token = $this->resolveCurrentToken($request);

        return ! $token instanceof McpAccessToken
            || ! $token->allowsYear($fiscalYear->year);
    }

    private function resolveCurrentToken(Request $request): ?McpAccessToken
    {
        // Laravel\Mcp\Request には HTTP attributes が無いため、
        // token 自体は現在の Illuminate request から取得する。
        $httpRequest = request();

        if (! $httpRequest instanceof HttpRequest) {
            return null;
        }

        $mcpUser = $request->user();
        $httpUser = $httpRequest->user();

        if (
            $mcpUser !== null
            && $httpUser !== null
            && $mcpUser->getAuthIdentifier() !== $httpUser->getAuthIdentifier()
        ) {
            throw new LogicException('MCP request user and HTTP request user diverged.');
        }

        $token = $httpRequest->attributes->get(McpAccessToken::CURRENT_REQUEST_ATTRIBUTE);

        return $token instanceof McpAccessToken ? $token : null;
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
