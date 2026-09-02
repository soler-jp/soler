<?php

namespace App\Data;

class NormalizedMerchant
{
    /**
     * @param  list<string>  $strippedTokens  正規化過程で除去したトークン(audit / raw_pattern 保存用)
     */
    public function __construct(
        public readonly string $normalizedKey,
        public readonly array $strippedTokens = [],
    ) {}
}
