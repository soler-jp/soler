<?php

namespace App\Services\CreditCardImport\MerchantNormalizers;

/**
 * Rakuten/Orico のような source 固有の剥がし処理を必要としないカード会社向けの汎用 Normalizer。
 *
 * source は動的に受け取る。Registry が未登録 source に対して new して返す用途を想定。
 * Saison / Aeon の CSV のように merchant 名にカード会社側のプレフィックスが付かないケースを
 * 共通正規化(kana/英数/空白/大文字化)のみで扱う。
 */
class GenericMerchantNormalizer extends AbstractMerchantNormalizer
{
    public function __construct(
        private readonly string $source,
    ) {}

    public function source(): string
    {
        return $this->source;
    }
}
