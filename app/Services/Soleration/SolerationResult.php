<?php

namespace App\Services\Soleration;

use App\Concerns\SkipActorGuard;
use App\Models\Transaction;
use Illuminate\Support\Collection;

/**
 * Soleration 出力の値オブジェクト。
 *
 * MVP では `summary` と `sources` の2フィールドのみ保持する。
 * `assumptions` / `calculations` / `warnings` は上位の Soleration
 * (FiscalYear, BlueReturn 等) で必要になった時点で追加する。
 */
#[SkipActorGuard('副作用を持たない値オブジェクト。認可は生成側の TransactionSolerator で行う。')]
class SolerationResult
{
    /**
     * @param  Collection<int, Transaction>  $sources
     */
    public function __construct(
        public readonly string $summary,
        public readonly Collection $sources,
    ) {}
}
