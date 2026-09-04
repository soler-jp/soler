<?php

namespace App\Data;

/**
 * 明細行 1 つあたりの「取引先選択 UI」のための描画データ。
 *
 * - parseCandidates:      normalize+split で作った候補文字列。UI で「parse 候補」列に並べる
 * - relevantCounterparties: normalized_key のトークン一致でフィルタ済みの既存 CP (+ exact suggestion CP)
 * - allCounterparties:    事業体の全 CP (expand ボタン用)
 * - suggestion:           既存 alias 検索の結果 (exact / cross_source / null)
 *
 * suggestion が exact のときは Blade の pre-check + registerAttrs fallback に使う。
 */
final class CreditCardLineCounterpartyOptions
{
    /**
     * @param  list<string>  $parseCandidates
     * @param  list<array{id: int, name: string}>  $relevantCounterparties
     * @param  list<array{id: int, name: string}>  $allCounterparties
     */
    public function __construct(
        public readonly string $source,
        public readonly string $normalizedKey,
        public readonly array $parseCandidates,
        public readonly array $relevantCounterparties,
        public readonly array $allCounterparties,
        public readonly ?CounterpartyAliasSuggestion $suggestion,
    ) {}

    public function hasSuggestion(): bool
    {
        return $this->suggestion !== null;
    }

    /**
     * 学習済み exact 一致がある場合の CP id。UI の pre-check / registerAttrs fallback に使う。
     */
    public function exactSuggestionCounterpartyId(): ?int
    {
        if ($this->suggestion === null) {
            return null;
        }

        if (! $this->suggestion->isExact()) {
            return null;
        }

        return (int) $this->suggestion->counterparty->id;
    }

    /**
     * 既存 CP と case-insensitive で名前が一致する parse 候補を除外したリスト。
     *
     * 両者を並べると同じ文字列のボタンが 2 つ表示されて紛らわしいので、
     * 既存 CP 側を優先して parse 候補側を落とす。
     * (どちらを押しても TransactionRegistrar の firstOrCreate で同じ CP に落ちる = 実害はないが、
     *  UI の重複を消すのが目的)
     *
     * dedup は「関連 CP」だけでなく「全 CP」に対しても行う(expand した瞬間に同名 CP が出現するのを防ぐ)。
     *
     * @return list<string>
     */
    public function dedupedParseCandidates(): array
    {
        $existingLower = [];
        foreach ($this->allCounterparties as $cp) {
            $existingLower[mb_strtolower($cp['name'])] = true;
        }

        $out = [];
        foreach ($this->parseCandidates as $candidate) {
            if (isset($existingLower[mb_strtolower($candidate)])) {
                continue;
            }
            $out[] = $candidate;
        }

        return $out;
    }
}
