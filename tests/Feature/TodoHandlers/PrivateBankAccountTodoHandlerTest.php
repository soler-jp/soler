<?php

namespace Tests\Feature\TodoHandlers;

use App\Models\BankAccount;
use App\Models\Todo;
use App\Models\User;
use App\TodoHandlers\PrivateBankAccountTodoHandler;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivateBankAccountTodoHandlerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function validateは銀行口座行をtrimする(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
        ]);

        $validated = app(PrivateBankAccountTodoHandler::class)->validate($todo, [
            'bank_accounts' => [
                ['label' => '  ひかり青空銀行(1234)  '],
                ['label' => '  みらい星銀行(5678)  '],
            ],
        ]);

        $this->assertSame([
            'bank_accounts' => [
                ['label' => 'ひかり青空銀行(1234)'],
                ['label' => 'みらい星銀行(5678)'],
            ],
        ], $validated);
    }

    #[Test]
    public function validateは不正な入力を拒否する(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
        ]);

        $this->expectException(ValidationException::class);

        app(PrivateBankAccountTodoHandler::class)->validate($todo, [
            'bank_accounts' => [
                ['label' => ''],
            ],
        ]);
    }

    #[Test]
    public function executeは銀行口座を登録してtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-01 13:00:00');

        try {
            app(PrivateBankAccountTodoHandler::class)->execute($todo, [
                'bank_accounts' => [
                    ['label' => 'ひかり青空銀行(1234)'],
                    ['label' => 'みらい星銀行(5678)'],
                ],
            ], $user);
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();
        $ownerLoanAccount = $businessUnit->getAccountByName('事業主借');

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-01 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行(1234)',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerLoanAccount?->id,
            'name' => 'ひかり青空銀行(1234)',
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerLoanAccount?->id,
            'name' => 'みらい星銀行(5678)',
        ]);
    }

    #[Test]
    public function executeは権限のないユーザーを拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この Todo を実行する権限がありません。');

        app(PrivateBankAccountTodoHandler::class)->execute($todo, [
            'bank_accounts' => [
                ['label' => 'ひかり青空銀行(1234)'],
            ],
        ], $otherUser);
    }
}
