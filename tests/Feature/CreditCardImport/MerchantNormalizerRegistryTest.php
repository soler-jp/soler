<?php

namespace Tests\Feature\CreditCardImport;

use App\Services\CreditCardImport\MerchantNormalizers\GenericMerchantNormalizer;
use App\Services\CreditCardImport\MerchantNormalizers\MerchantNormalizerRegistry;
use App\Services\CreditCardImport\MerchantNormalizers\OricoMerchantNormalizer;
use App\Services\CreditCardImport\MerchantNormalizers\RakutenMerchantNormalizer;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class MerchantNormalizerRegistryTest extends TestCase
{
    #[Test]
    #[TestWith(['rakuten_csv_v1', RakutenMerchantNormalizer::class])]
    #[TestWith(['orico_csv_v1', OricoMerchantNormalizer::class])]
    public function 専用_normalizer_を持つ_source_は該当クラスを返す(string $source, string $expectedClass): void
    {
        $registry = app(MerchantNormalizerRegistry::class);

        $this->assertInstanceOf($expectedClass, $registry->resolve($source));
        $this->assertTrue($registry->hasDedicated($source));
    }

    #[Test]
    #[TestWith(['saison_csv_v1'])]
    #[TestWith(['aeon_csv_v1'])]
    #[TestWith(['unknown_csv_v1'])]
    public function 未登録_source_は_generic_にフォールバックする(string $source): void
    {
        $registry = app(MerchantNormalizerRegistry::class);
        $normalizer = $registry->resolve($source);

        $this->assertInstanceOf(GenericMerchantNormalizer::class, $normalizer);
        $this->assertSame($source, $normalizer->source());
        $this->assertFalse($registry->hasDedicated($source));
    }

    #[Test]
    public function generic_フォールバックでも共通正規化が効く(): void
    {
        $registry = app(MerchantNormalizerRegistry::class);
        $normalized = $registry->resolve('saison_csv_v1')->normalize('ｽﾀｰﾊﾞｯｸｽ ｺｰﾋｰ');

        $this->assertSame('スターバックス コーヒー', $normalized->normalizedKey);
    }

    #[Test]
    public function 登録済み_source_一覧を返す(): void
    {
        $registry = app(MerchantNormalizerRegistry::class);

        $this->assertEqualsCanonicalizing(
            ['rakuten_csv_v1', 'orico_csv_v1'],
            $registry->dedicatedSources(),
        );
    }
}
