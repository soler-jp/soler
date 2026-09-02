<?php

namespace App\Services;

use App\Concerns\AuthorizesBusinessUnitAccess;
use App\Data\CounterpartyAliasSuggestion;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use App\Models\User;
use InvalidArgumentException;

class CounterpartyAliasResolver
{
    use AuthorizesBusinessUnitAccess;

    public const SOURCE_MAX_LENGTH = 32;

    /**
     * 与えられた normalized_key に一致する alias を検索し、Counterparty 候補を返す。
     *
     * まず (business_unit, source, normalized_key) の完全一致を探す (CONFIDENCE_EXACT)。
     * ヒットしなければ、同一 business_unit 内で normalized_key だけが一致する alias を探す (CONFIDENCE_CROSS_SOURCE)。
     * ただし cross_source で複数の Counterparty が候補になる場合は「曖昧」とみなして null を返す。
     * どちらも該当しなければ null。
     *
     * normalized_key は呼び出し側で正規化済み(半角/全角統一・空白除去・大文字化 等)である前提。
     * Resolver 自身では正規化を行わないため、AMAZON.CO.JP と amazon.co.jp は別 alias として扱われる。
     */
    public function resolve(
        BusinessUnit $businessUnit,
        string $source,
        string $normalizedKey,
        ?User $actor,
    ): ?CounterpartyAliasSuggestion {
        $this->authorizeBusinessUnitAccess($businessUnit, $actor);
        $this->guardSource($source);
        $this->guardNormalizedKey($normalizedKey);

        $exact = CounterpartyAlias::query()
            ->where('business_unit_id', $businessUnit->id)
            ->where('source', $source)
            ->where('normalized_key', $normalizedKey)
            ->with('counterparty')
            ->first();

        if ($exact !== null) {
            return new CounterpartyAliasSuggestion(
                counterparty: $exact->counterparty,
                confidence: CounterpartyAliasSuggestion::CONFIDENCE_EXACT,
                matchedSource: $exact->source,
            );
        }

        $crossSourceCandidates = CounterpartyAlias::query()
            ->where('business_unit_id', $businessUnit->id)
            ->where('normalized_key', $normalizedKey)
            ->with('counterparty')
            ->get();

        if ($crossSourceCandidates->isEmpty()) {
            return null;
        }

        if ($crossSourceCandidates->pluck('counterparty_id')->unique()->count() > 1) {
            // 同じ normalized_key が別々の Counterparty に学習されており、どれを推すか決められない。
            // 自動採用すると誤リンクの温床になるので、UI 側での明示的な選択に委ねる。
            return null;
        }

        $picked = $crossSourceCandidates->sortBy('id')->first();

        return new CounterpartyAliasSuggestion(
            counterparty: $picked->counterparty,
            confidence: CounterpartyAliasSuggestion::CONFIDENCE_CROSS_SOURCE,
            matchedSource: $picked->source,
        );
    }

    /**
     * (business_unit, source, normalized_key) に対して counterparty を学習する。
     * 既に別の counterparty が学習されていれば上書きする。
     *
     * normalized_key は呼び出し側で正規化済みである前提(resolve() と同じ契約)。
     */
    public function record(
        Counterparty $counterparty,
        string $source,
        string $normalizedKey,
        ?string $rawPattern,
        User $actor,
    ): CounterpartyAlias {
        $this->authorizeBusinessUnitAccess($counterparty, $actor);
        $this->guardSource($source);
        $this->guardNormalizedKey($normalizedKey);

        return CounterpartyAlias::query()->updateOrCreate(
            [
                'business_unit_id' => $counterparty->business_unit_id,
                'source' => $source,
                'normalized_key' => $normalizedKey,
            ],
            [
                'counterparty_id' => $counterparty->id,
                'raw_pattern' => $rawPattern,
                'created_by' => $actor->id,
            ],
        );
    }

    protected function guardNormalizedKey(string $normalizedKey): void
    {
        if (trim($normalizedKey) === '') {
            throw new InvalidArgumentException('normalized_key は空にできません。');
        }
    }

    protected function guardSource(string $source): void
    {
        $trimmed = trim($source);

        if ($trimmed === '') {
            throw new InvalidArgumentException('source は空にできません。');
        }

        if (mb_strlen($source) > self::SOURCE_MAX_LENGTH) {
            throw new InvalidArgumentException(sprintf('source は %d 文字以内で指定してください。', self::SOURCE_MAX_LENGTH));
        }
    }
}
