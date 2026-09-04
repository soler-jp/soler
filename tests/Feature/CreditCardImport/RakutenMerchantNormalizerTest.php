<?php

namespace Tests\Feature\CreditCardImport;

use App\Services\CreditCardImport\MerchantNormalizers\RakutenMerchantNormalizer;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\Attributes\Test;
use PHPUnit\Framework\Attributes\TestWith;
use Tests\TestCase;

class RakutenMerchantNormalizerTest extends TestCase
{
    // テストで使う店名は全国区のブランドのみ。ETC の区間名は架空。
    private RakutenMerchantNormalizer $normalizer;

    protected function setUp(): void
    {
        parent::setUp();

        $this->normalizer = new RakutenMerchantNormalizer;
    }

    #[Test]
    public function source_は_rakuten_csv_v1(): void
    {
        $this->assertSame('rakuten_csv_v1', $this->normalizer->source());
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
            'VISA国内利用 (VS marker + 全角/半角混在)' => [
                'ＶＩＳＡ国内利用　VS APPLE COM BILL',
                'APPLE COM BILL',
            ],
            'VISA海外利用 (VS marker なし)' => [
                'ＶＩＳＡ海外利用　SPOTIFY P43FFE42DD',
                'SPOTIFY P43FFE42DD',
            ],
            'JCB国内利用 QP + 半角カナ' => [
                'ＪＣＢ国内利用　QP  ｾﾌﾞﾝ-ｲﾚﾌﾞﾝ',
                'セブン-イレブン',
            ],
            '楽天SP + 末尾6桁リファレンス除去' => [
                '楽天ＳＰ　マクドナルドアプリ　        700725',
                'マクドナルドアプリ',
            ],
            '楽天SP + アプリ suffix 保持' => [
                '楽天ＳＰ　ローソンアプリ　        704260',
                'ローソンアプリ',
            ],
            'ETC 明細は路線情報を含めず "ETC" に集約する (楽天カード表記, 架空の区間)' => [
                'ＥＴＣカード売上　ﾂﾊﾞｷﾏﾁ       ｻｸﾗｼ',
                'ETC',
            ],
            'AMAZON.CO.JP (国内利用)' => [
                'ＶＩＳＡ国内利用　VS AMAZON.CO.JP',
                'AMAZON.CO.JP',
            ],
            'プレフィックスなし (国内 merchant, 全角空白正規化のみ)' => [
                'スターバックス　コーヒー',
                'スターバックス コーヒー',
            ],
        ];
    }

    #[Test]
    public function 剥がしたトークンが_stripped_tokens_に記録される(): void
    {
        $normalized = $this->normalizer->normalize('楽天ＳＰ　マクドナルドアプリ　        700725');

        $this->assertContains('楽天SP', $normalized->strippedTokens);
        $this->assertContains('700725', $normalized->strippedTokens);
    }

    #[Test]
    #[TestWith([''])]
    #[TestWith(['   '])]
    #[TestWith(["\t\n"])]
    public function 空文字_空白のみは例外(string $raw): void
    {
        $this->expectException(InvalidArgumentException::class);

        $this->normalizer->normalize($raw);
    }

    #[Test]
    #[DataProvider('paymentMethodSamples')]
    public function 決済方法の表記を正規化から除外する(string $raw, string $expected): void
    {
        $this->assertSame($expected, $this->normalizer->normalize($raw)->normalizedKey);
    }

    /**
     * @return array<string, array{0: string, 1: string}>
     */
    public static function paymentMethodSamples(): array
    {
        return [
            'NFC suffix' => ['aaa商店／ＮＦＣ', 'aaa商店'],
            'QP prefix' => ['ＱＰ／コンビニエンスストア', 'コンビニエンスストア'],
        ];
    }

    #[Test]
    public function etc_明細の路線情報は_stripped_tokens_に残る(): void
    {
        $normalized = $this->normalizer->normalize('ＥＴＣカード売上　ﾂﾊﾞｷﾏﾁ       ｻｸﾗｼ');

        $this->assertSame('ETC', $normalized->normalizedKey);
        $this->assertContains('ETCカード売上', $normalized->strippedTokens);
        $this->assertContains('ツバキマチ サクラシ', $normalized->strippedTokens);
    }
}
