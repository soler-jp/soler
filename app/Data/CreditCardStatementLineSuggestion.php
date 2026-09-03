<?php

namespace App\Data;

class CreditCardStatementLineSuggestion
{
    /**
     * @param  list<string>  $strippedTokens  正規化過程で剥がしたトークン
     */
    public function __construct(
        public readonly string $source,
        public readonly string $normalizedKey,
        public readonly array $strippedTokens,
        public readonly ?CounterpartyAliasSuggestion $suggestion,
    ) {}

    public function hasSuggestion(): bool
    {
        return $this->suggestion !== null;
    }
}
