<?php

namespace App\Services\CreditCardImport\MerchantNormalizers;

use App\Concerns\SkipActorGuard;
use App\Data\NormalizedMerchant;
use InvalidArgumentException;

#[SkipActorGuard('明細文字列の正規化処理。認可対象のリソースを持たない。呼び出し側で actor をガードする。')]
abstract class AbstractMerchantNormalizer
{
    /**
     * 対応する source キー(通常は CreditCardCsvParser の key() と一致させる)
     */
    abstract public function source(): string;

    /**
     * 空文字/空白のみの入力は契約違反として拒否する
     * (CounterpartyAliasResolver の空 normalized_key 拒否と整合させる)。
     */
    public function normalize(string $rawMerchantName): NormalizedMerchant
    {
        if (trim($rawMerchantName) === '') {
            throw new InvalidArgumentException('merchant name は空にできません。');
        }

        $stripped = [];
        $working = $this->applyCommonPreNormalization($rawMerchantName);
        $working = $this->stripPaymentMethodTokens($working, $stripped);
        $working = $this->stripSourceSpecificTokens($working, $stripped);
        $working = $this->applyCommonPostNormalization($working);

        return new NormalizedMerchant(
            normalizedKey: $working,
            strippedTokens: $stripped,
        );
    }

    /**
     * カード会社ごとの接頭辞・末尾ノイズを剥がす。
     * デフォルトは何もしない(共通前処理・後処理のみで足りるカード会社向け)。
     *
     * @param  list<string>  $stripped  除去したトークンをここに追加する
     */
    protected function stripSourceSpecificTokens(string $value, array &$stripped): string
    {
        return $value;
    }

    /**
     * ソース固有処理より前に走らせる共通前処理。
     * 全角空白→半角、全角英数→半角、半角カナ→全角(濁点結合)、連続空白除去、trim。
     */
    protected function applyCommonPreNormalization(string $value): string
    {
        $value = str_replace('　', ' ', $value);
        $value = mb_convert_kana($value, 'aKV', 'UTF-8');

        return $this->collapseWhitespace($value);
    }

    /**
     * ソース固有処理の後に走らせる共通後処理。
     * ラテン部を大文字化(日本語には影響しない)し、再度空白を畳む。
     */
    protected function applyCommonPostNormalization(string $value): string
    {
        return $this->collapseWhitespace(mb_strtoupper($value, 'UTF-8'));
    }

    protected function collapseWhitespace(string $value): string
    {
        return trim((string) preg_replace('/\s+/u', ' ', $value));
    }

    /**
     * カード明細に付加される決済手段ラベルを除去する。
     * QP は先頭、NFC は末尾に現れることがあり、店舗名の identity には含めない。
     *
     * @param  list<string>  $stripped
     */
    protected function stripPaymentMethodTokens(string $value, array &$stripped): string
    {
        if (preg_match('/^QP\s*[\/／]\s*/u', $value, $matches) === 1) {
            $stripped[] = trim($matches[0]);
            $value = (string) preg_replace('/^QP\s*[\/／]\s*/u', '', $value, 1);
        }

        if (preg_match('/\s*[\/／]\s*NFC$/u', $value, $matches) === 1) {
            $stripped[] = trim($matches[0]);
            $value = (string) preg_replace('/\s*[\/／]\s*NFC$/u', '', $value, 1);
        }

        return $value;
    }

    /**
     * ETC 明細を統一 normalized_key に集約する。
     *
     * 路線情報 (例: "サクラシ→ツバキマチ") は取引メタデータであって「取引先の identity」ではない。
     * 全 ETC 明細を単一の Counterparty (例: "ETC" / "NEXCO西日本") に紐付けたいので、
     * $prefix (Rakuten: "ETCカード売上", Orico: "ETC" 等) にマッチしたら normalized_key を "ETC" に潰す。
     * 剥がしたプレフィックスと路線情報は strippedTokens に残す (audit / raw_pattern 保存用)。
     *
     * @param  list<string>  $stripped
     */
    protected function collapseIfEtcPrefixed(string $value, string $prefix, array &$stripped): ?string
    {
        $pattern = '/^'.preg_quote($prefix, '/').'\s+(.*)$/u';

        if (preg_match($pattern, $value, $matches) !== 1) {
            return null;
        }

        $stripped[] = $prefix;
        $route = trim($matches[1]);
        if ($route !== '') {
            $stripped[] = $route;
        }

        return 'ETC';
    }
}
