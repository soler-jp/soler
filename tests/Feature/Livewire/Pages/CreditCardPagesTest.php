<?php

namespace Tests\Feature\Livewire\Pages;

use App\Livewire\Pages\CreditCardIndex;
use App\Livewire\Pages\CreditCardShow;
use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreditCardPagesTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 一覧ページで会計年度の月別取込状況を表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード一覧表示']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);
        $unit->activateFiscalYear($fiscalYear, $user);

        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(CreditCardIndex::class)
            ->assertSee('Orico VISA (8765)')
            ->assertSee('事業用')
            ->assertSee('1月')
            ->assertSee('8月')
            ->assertSee('○')
            ->assertSee('×')
            ->assertDontSee('CSV形式: Orico');
    }

    #[Test]
    public function 詳細ページで月タブと明細一覧を表示できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード詳細表示']);
        $unit->createFiscalYear(2026, $user);

        $creditCard = $unit->createCreditCard([
            'name' => '楽天カード JCB (4321)',
            'issuer_name' => '楽天カード',
            'network' => 'jcb',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
            'parser_key' => 'rakuten_csv_v1',
            'is_active' => true,
        ], $user);

        $august = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
            'total_amount' => 12000,
        ]);
        $july = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 7,
            'total_amount' => 8000,
        ]);

        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $august->id,
            'merchant_name' => 'テスト商店',
            'description' => '備品購入',
            'amount' => 12000,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ]);
        CreditCardStatementLine::factory()->create([
            'credit_card_statement_id' => $july->id,
            'merchant_name' => '先月の店舗',
            'description' => '交通費',
            'amount' => 8000,
            'status' => CreditCardStatementLine::STATUS_REGISTERED,
            'is_active' => true,
        ]);

        Livewire::actingAs($user)
            ->test(CreditCardShow::class, ['creditCard' => $creditCard])
            ->assertSee('楽天カード JCB (4321)')
            ->assertSee('CSV取り込み')
            ->assertSee('2026年8月')
            ->assertSee('2026年7月')
            ->assertSee('12,000円')
            ->assertSee('1件')
            ->assertSee('テスト商店')
            ->assertSee('備品購入')
            ->call('selectStatement', $july->id)
            ->assertSee('8,000円')
            ->assertSee('先月の店舗')
            ->assertSee('交通費');
    }
}
