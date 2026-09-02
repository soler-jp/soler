<?php

namespace App\Services\CreditCardImport\MerchantNormalizers;

class RakutenMerchantNormalizer extends AbstractMerchantNormalizer
{
    public function source(): string
    {
        return 'rakuten_csv_v1';
    }

    /**
     * 楽天カードの明細プレフィックスと末尾リファレンス番号を除去する。
     * (soler 側では明細は「経費」として扱う。ここで剥がすのはあくまで
     *  楽天カード CSV が付ける発行会社側の表記ラベル)
     *
     * - ＶＩＳＡ国内利用 / ＶＩＳＡ海外利用 (国内は "VS " が続くことが多い)
     * - ＪＣＢ国内利用 QP (QuicPay)
     * - 楽天ＳＰ (スーパーポイントアプリ経由の決済)
     * - ＥＴＣカード売上 (楽天カード CSV 上の ETC 明細のラベル。カード発行会社視点の呼称)
     * - 末尾 6 桁のリファレンス番号 (楽天ＳＰの取引ID)
     *
     * 「アプリ」suffix は残す。同じ実店舗でも決済経路(楽天SPアプリ経由 vs QP経由)で
     * normalized_key が別になる方が、学習時にユーザーが違いを把握しやすい。
     * 同じ Counterparty に紐付けたければ両方の alias を同じ CP に学習させれば足りる。
     */
    protected function stripSourceSpecificTokens(string $value, array &$stripped): string
    {
        // ETC 明細は路線情報を含めず normalized_key = "ETC" に集約する。
        $etc = $this->collapseIfEtcPrefixed($value, 'ETCカード売上', $stripped);
        if ($etc !== null) {
            return $etc;
        }

        $prefixPatterns = [
            '/^VISA(?:国内|海外)利用\s+(?:VS\s+)?/u',
            '/^JCB国内利用\s+QP\s+/u',
            '/^楽天SP\s+/u',
        ];

        foreach ($prefixPatterns as $pattern) {
            if (preg_match($pattern, $value, $matches) === 1) {
                $stripped[] = rtrim($matches[0]);
                $value = (string) preg_replace($pattern, '', $value, 1);
                break;
            }
        }

        if (preg_match('/\s+(\d{6})$/u', $value, $matches) === 1) {
            $stripped[] = $matches[1];
            $value = (string) preg_replace('/\s+\d{6}$/u', '', $value, 1);
        }

        return $value;
    }
}
