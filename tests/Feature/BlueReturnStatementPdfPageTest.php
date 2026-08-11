<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BlueReturnStatementPdfPageTest extends TestCase
{
    use RefreshDatabase;

    private const FROM_2023_SOURCE_PDF_URL = 'https://www.nta.go.jp/taxes/shiraberu/shinkoku/yoshiki/01/shinkokusho/pdf/r05/10.pdf';

    private const TAX_RETURN_FORM_INDEX_URL = 'https://www.nta.go.jp/taxes/shiraberu/shinkoku/yoshiki/01/shinkokusho/r06.htm';

    #[Test]
    public function 青色申告決算書_pdfページを表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業']);
        $unit->createFiscalYear(2025, $user);

        $response = $this->actingAs($user)->get(route('blue-return-statement.pdf.show'));

        $response->assertOk();
        $response->assertSee('青色申告決算書PDF');
        $response->assertSee('令和五年分以降用');
        $response->assertSee('PDFを出力');
    }

    #[Test]
    public function 青色申告決算書_pdfをインライン表示で出力できる(): void
    {
        $this->skipIfFrom2023BackgroundsAreUnavailable();

        $user = User::factory()->create(['name' => '山田 太郎']);
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業']);
        $unit->createFiscalYear(2025, $user);

        $response = $this->actingAs($user)->post(route('blue-return-statement.pdf.download'), [
            'blue_return_deduction' => 650000,
            'name' => '山田 太郎',
            'name_kana' => 'ヤマダ タロウ',
            'business_type' => 'ソフトウェア開発業',
        ]);

        $response->assertOk();
        $response->assertHeader('content-type', 'application/pdf');
        $response->assertHeader('content-disposition', 'inline; filename="blue-return-statement-2025.pdf"');
        $this->assertSame(4, preg_match_all('/\/Type\s*\/Page\b/', (string) $response->getContent()));
    }

    #[Test]
    public function 青色申告特別控除額が不正ならバリデーションエラーになる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業']);
        $unit->createFiscalYear(2025, $user);

        $response = $this
            ->from(route('blue-return-statement.pdf.show'))
            ->actingAs($user)
            ->post(route('blue-return-statement.pdf.download'), [
                'blue_return_deduction' => -1,
            ]);

        $response->assertRedirect(route('blue-return-statement.pdf.show'));
        $response->assertSessionHasErrors('blue_return_deduction');
    }

    private function skipIfFrom2023BackgroundsAreUnavailable(): void
    {
        foreach (range(1, 4) as $page) {
            $backgroundPath = resource_path("blue-return/templates/from2023/background/page{$page}.png");

            if (is_file($backgroundPath)) {
                continue;
            }

            $this->markTestSkipped(
                'from2023 用の背景 PNG はリポジトリに含めていません。'
                    .' 国税庁の「所得税青色申告決算書（一般用）〖令和5年分以降用〗」PDF から背景PNGを作成して、'
                    .' `resources/blue-return/templates/from2023/background/` に配置してください。'
                    .' 取得元: '.self::FROM_2023_SOURCE_PDF_URL
                    .' / 一覧ページ: '.self::TAX_RETURN_FORM_INDEX_URL
            );
        }
    }
}
