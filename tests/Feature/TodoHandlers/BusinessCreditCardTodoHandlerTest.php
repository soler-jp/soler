<?php

namespace Tests\Feature\TodoHandlers;

use App\Models\CreditCard;
use App\Models\Todo;
use App\Models\User;
use App\TodoHandlers\BusinessCreditCardTodoHandler;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BusinessCreditCardTodoHandlerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function validateは入力を整形して内部登録形式へ変換する(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
        ]);

        $validated = app(BusinessCreditCardTodoHandler::class)->validate($todo, [
            'credit_cards' => [
                [
                    'issuer_key' => 'orico',
                    'network' => 'visa',
                    'last_four' => ' 8765 ',
                ],
                [
                    'issuer_key' => 'other',
                    'issuer_other' => ' 交通系提携カード ',
                    'network' => 'other',
                    'last_four' => '',
                ],
            ],
        ]);

        $this->assertSame([
            'credit_cards' => [
                [
                    'name' => 'Orico VISA (8765)',
                    'issuer_name' => 'Orico',
                    'network' => 'visa',
                    'last_four' => '8765',
                    'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
                    'parser_key' => 'orico_csv_v1',
                    'is_active' => true,
                ],
                [
                    'name' => '交通系提携カード その他',
                    'issuer_name' => '交通系提携カード',
                    'network' => 'その他',
                    'last_four' => null,
                    'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
                    'parser_key' => 'generic_csv_v1',
                    'is_active' => true,
                ],
            ],
        ], $validated);
    }

    #[Test]
    public function validateは不正な入力を拒否する(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
        ]);

        $this->expectException(ValidationException::class);

        app(BusinessCreditCardTodoHandler::class)->validate($todo, [
            'credit_cards' => [
                [
                    'issuer_key' => 'other',
                    'issuer_other' => '',
                    'network' => 'visa',
                    'last_four' => '12ab',
                ],
            ],
        ]);
    }

    #[Test]
    public function executeはクレジットカードを登録してtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用カード登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-12 13:00:00');

        try {
            app(BusinessCreditCardTodoHandler::class)->execute($todo, [
                'credit_cards' => [
                    [
                        'name' => 'Orico VISA (8765)',
                        'issuer_name' => 'Orico',
                        'network' => 'visa',
                        'last_four' => '8765',
                        'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
                        'parser_key' => 'orico_csv_v1',
                        'is_active' => true,
                    ],
                    [
                        'name' => 'セゾンカード Mastercard',
                        'issuer_name' => 'セゾンカード',
                        'network' => 'mastercard',
                        'last_four' => null,
                        'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
                        'parser_key' => 'generic_csv_v1',
                        'is_active' => true,
                    ],
                ],
            ], $user);
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();
        $liabilityAccount = $businessUnit->getAccountByName('未払金');

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-12 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('credit_cards', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'Orico VISA (8765)',
            'issuer_name' => 'Orico',
            'network' => 'visa',
            'last_four' => '8765',
            'parser_key' => 'orico_csv_v1',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
        ]);
        $this->assertDatabaseHas('credit_cards', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'セゾンカード Mastercard',
            'issuer_name' => 'セゾンカード',
            'network' => 'mastercard',
            'parser_key' => 'generic_csv_v1',
            'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $liabilityAccount?->id,
            'name' => 'Orico VISA (8765)',
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $liabilityAccount?->id,
            'name' => 'セゾンカード Mastercard',
        ]);
    }

    #[Test]
    public function executeは権限のないユーザーを拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用カード登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_BUSINESS_CREDIT_CARD,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この Todo を実行する権限がありません。');

        app(BusinessCreditCardTodoHandler::class)->execute($todo, [
            'credit_cards' => [
                [
                    'name' => 'Orico VISA (8765)',
                    'issuer_name' => 'Orico',
                    'network' => 'visa',
                    'last_four' => '8765',
                    'ownership_type' => CreditCard::OWNERSHIP_TYPE_BUSINESS,
                    'parser_key' => 'orico_csv_v1',
                    'is_active' => true,
                ],
            ],
        ], $otherUser);
    }
}
