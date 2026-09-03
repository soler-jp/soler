<?php

namespace App\Services\CreditCardImport\MerchantNormalizers;

use App\Concerns\SkipActorGuard;

/**
 * source (parser key) → Normalizer の解決を担う。
 *
 * 登録済みの source (rakuten_csv_v1 / orico_csv_v1 等) は対応する専用 Normalizer を返す。
 * 未登録の source (saison_csv_v1 / aeon_csv_v1 / 将来追加される新形式) は
 * GenericMerchantNormalizer にフォールバックし、共通正規化のみを適用する。
 *
 * カード会社側のプレフィックス除去は個別 Normalizer に閉じ、Registry はディスパッチだけ担う。
 */
#[SkipActorGuard('Normalizer 選択レジストリ。認可対象のリソースを持たない。')]
class MerchantNormalizerRegistry
{
    /**
     * @param  iterable<int, AbstractMerchantNormalizer>  $normalizers  source ごとに専用挙動を持つ Normalizer 群
     */
    public function __construct(
        private readonly iterable $normalizers,
    ) {}

    public function resolve(string $source): AbstractMerchantNormalizer
    {
        foreach ($this->normalizers as $normalizer) {
            if ($normalizer->source() === $source) {
                return $normalizer;
            }
        }

        return new GenericMerchantNormalizer($source);
    }

    public function hasDedicated(string $source): bool
    {
        foreach ($this->normalizers as $normalizer) {
            if ($normalizer->source() === $source) {
                return true;
            }
        }

        return false;
    }

    /**
     * @return list<string>
     */
    public function dedicatedSources(): array
    {
        $sources = [];

        foreach ($this->normalizers as $normalizer) {
            $sources[] = $normalizer->source();
        }

        return $sources;
    }
}
