<?php

namespace Tests\Feature;

use App\Livewire\Pages\CreditCardIndex;
use App\Livewire\Pages\CreditCardShow;
use App\Models\CreditCard;
use App\Models\CreditCardStatement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Route;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreditCardPageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function クレジットカード一覧ページが表示される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード一覧']);
        $unit->createFiscalYear(2026, $user);
        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
        ]);

        $response = $this->actingAs($user)->get(route('credit-cards.index'));

        $response->assertOk();
        $response->assertSee(__('credit_cards.title'));
        $response->assertSee($creditCard->name);
        $response->assertSeeLivewire(CreditCardIndex::class);
        $response->assertSeeLivewire(CreditCardShow::class);
    }

    #[Test]
    public function クレジットカード詳細routeは存在しない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード詳細']);
        $unit->createFiscalYear(2026, $user);
        $creditCard = $unit->createCreditCard([
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'orico_csv_v1',
            'is_active' => true,
        ], $user);

        CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2026,
            'statement_month' => 8,
        ]);

        $this->assertFalse(Route::has('credit-cards.show'));
    }

    #[Test]
    public function 別事業体のカードは一覧ページに表示されない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '自分の事業体']);
        $unit->createFiscalYear(2026, $user);

        $otherUser = User::factory()->create();
        $otherUnit = $otherUser->createBusinessUnitWithDefaults(['name' => '他人の事業体']);
        $otherUnit->createFiscalYear(2026, $otherUser);
        $otherCard = $otherUnit->createCreditCard([
            'name' => '楽天カード JCB (4321)',
            'issuer_name' => '楽天カード',
            'network' => 'jcb',
            'last_four' => '4321',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
            'parser_key' => 'rakuten_csv_v1',
            'is_active' => true,
        ], $otherUser);

        $this->actingAs($user)
            ->get(route('credit-cards.index'))
            ->assertOk()
            ->assertDontSee($otherCard->name);
    }
}
