<?php

namespace Tests\Feature\TodoHandlers;

use App\Models\CreditCard;
use App\Models\Todo;
use App\Models\User;
use App\TodoHandlers\PrivateCreditCardTodoHandler;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivateCreditCardTodoHandlerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function validateは入力を整形して内部登録形式へ変換する(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD,
        ]);

        $validated = app(PrivateCreditCardTodoHandler::class)->validate($todo, [
            'credit_cards' => [
                [
                    'issuer_key' => 'rakuten',
                    'network' => 'visa',
                    'last_four' => ' 8765 ',
                ],
            ],
        ]);

        $this->assertSame([
            'credit_cards' => [
                [
                    'name' => '楽天カード VISA (8765)',
                    'issuer_name' => '楽天カード',
                    'network' => 'visa',
                    'last_four' => '8765',
                    'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
                    'parser_key' => 'rakuten_csv_v1',
                    'is_active' => true,
                ],
            ],
        ], $validated);
    }

    #[Test]
    public function validateは不正な入力を拒否する(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD,
        ]);

        $this->expectException(ValidationException::class);

        app(PrivateCreditCardTodoHandler::class)->validate($todo, [
            'credit_cards' => [
                [
                    'issuer_key' => '',
                    'network' => 'visa',
                    'last_four' => '12345',
                ],
            ],
        ]);
    }

    #[Test]
    public function executeは個人用クレジットカードを登録してtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '個人用カード登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-12 13:00:00');

        try {
            app(PrivateCreditCardTodoHandler::class)->execute($todo, [
                'credit_cards' => [
                    [
                        'name' => '楽天カード VISA (8765)',
                        'issuer_name' => '楽天カード',
                        'network' => 'visa',
                        'last_four' => '8765',
                        'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
                        'parser_key' => 'rakuten_csv_v1',
                        'is_active' => true,
                    ],
                ],
            ], $user);
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();
        $ownerDrawAccount = $businessUnit->getAccountByName('事業主貸');

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-12 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('credit_cards', [
            'business_unit_id' => $businessUnit->id,
            'name' => '楽天カード VISA (8765)',
            'issuer_name' => '楽天カード',
            'network' => 'visa',
            'last_four' => '8765',
            'parser_key' => 'rakuten_csv_v1',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerDrawAccount?->id,
            'name' => '楽天カード VISA (8765)',
        ]);
    }

    #[Test]
    public function executeは権限のないユーザーを拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '個人用カード登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この Todo を実行する権限がありません。');

        app(PrivateCreditCardTodoHandler::class)->execute($todo, [
            'credit_cards' => [
                [
                    'name' => '楽天カード VISA (8765)',
                    'issuer_name' => '楽天カード',
                    'network' => 'visa',
                    'last_four' => '8765',
                    'ownership_type' => CreditCard::OWNERSHIP_TYPE_PERSONAL,
                    'parser_key' => 'rakuten_csv_v1',
                    'is_active' => true,
                ],
            ],
        ], $otherUser);
    }
}
