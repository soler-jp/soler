<?php

namespace App\Services\CreditCardImport\MerchantNormalizers;

class OricoMerchantNormalizer extends AbstractMerchantNormalizer
{
    public function source(): string
    {
        return 'orico_csv_v1';
    }

    /**
     * Orico の merchant 名は「利用店名 + 海外決済のレート情報」が一つの列に入るため、
     * 末尾のレート表記 (例: "3280.00 換算レート/ 1.0000円") を除去する。
     * また、ETC 明細は路線情報を含めず normalized_key = "ETC" に集約する。
     */
    protected function stripSourceSpecificTokens(string $value, array &$stripped): string
    {
        $etc = $this->collapseIfEtcPrefixed($value, 'ETC', $stripped);
        if ($etc !== null) {
            return $etc;
        }

        $rateSuffix = '/\s+\d+(?:\.\d+)?\s+換算レート\/\s*\d+(?:\.\d+)?\s*円\s*$/u';

        if (preg_match($rateSuffix, $value, $matches) === 1) {
            $stripped[] = trim($matches[0]);
            $value = (string) preg_replace($rateSuffix, '', $value, 1);
        }

        return $value;
    }
}
