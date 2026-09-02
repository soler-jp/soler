<?php

namespace Tests\Feature\CreditCardImport;

use App\Services\CreditCardImport\MerchantNormalizers\OricoMerchantNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OricoMerchantNormalizerTest extends TestCase
{
    // テストで使う店名は全国区のブランドのみ。ETC の地名は架空。
    private OricoMerchantNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->normalizer = new OricoMerchantNormalizer;
    }

    #[Test]
    public function source_は_orico_csv_v1(): void
    {
        $this->assertSame('orico_csv_v1', $this->normalizer->source());
    }

    #[Test]
    #[DataProvider('normalizationSamples')]
    public function 明細を正規化する(string $raw, string $expectedKey): void
    {
        $normalized = $this->normalizer->normalize($raw);

        $this->assertSame($expectedKey, $normalized->normalizedKey);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function normalizationSamples(): array
    {
        return [
            '海外決済 (全角レート表記)' => [
                'Design　　　　　　　　　３２８０．００　　　　　　　換算レート／　　　１．００００円',
                'DESIGN',
            ],
            '海外決済 (半角レート表記)' => [
                'AMAZON 22.00 換算レート/ 166.5909円',
                'AMAZON',
            ],
            'ETC 明細は路線情報を含めず "ETC" に集約する (架空の区間)' => [
                'ETC ツバキマチ　サクラシ',
                'ETC',
            ],
            'プレフィックス/レート suffix なし' => [
                'AMAZON.CO.JP',
                'AMAZON.CO.JP',
            ],
            '全角英字→半角+大文字化' => [
                'ｓｐｏｔｉｆｙ',
                'SPOTIFY',
            ],
        ];
    }

    #[Test]
    public function etc_明細の路線情報は_stripped_tokens_に残る(): void
    {
        $normalized = $this->normalizer->normalize('ETC ツバキマチ サクラシ');

        $this->assertSame('ETC', $normalized->normalizedKey);
        $this->assertContains('ETC', $normalized->strippedTokens);
        $this->assertContains('ツバキマチ サクラシ', $normalized->strippedTokens);
    }

    #[Test]
    public function 海外決済_suffix_が_stripped_tokens_に記録される(): void
    {
        $normalized = $this->normalizer->normalize('AMAZON 22.00 換算レート/ 166.5909円');

        $this->assertNotEmpty($normalized->strippedTokens);
        $joined = implode(' ', $normalized->strippedTokens);
        $this->assertStringContainsString('換算レート', $joined);
    }
}
