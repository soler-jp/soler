<?php

namespace Tests\Feature\TodoHandlers;

use App\Models\Todo;
use App\Models\User;
use App\TodoHandlers\PrivateCashTodoHandler;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivateCashTodoHandlerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function validateは現金行をtrimする(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
        ]);

        $validated = app(PrivateCashTodoHandler::class)->validate($todo, [
            'cash_accounts' => [
                ['label' => '  普段の財布  '],
                ['label' => '  自宅保管の現金  '],
            ],
        ]);

        $this->assertSame([
            'cash_accounts' => [
                ['label' => '普段の財布'],
                ['label' => '自宅保管の現金'],
            ],
        ], $validated);
    }

    #[Test]
    public function validateは不正な入力を拒否する(): void
    {
        $todo = Todo::factory()->make([
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
        ]);

        $this->expectException(ValidationException::class);

        app(PrivateCashTodoHandler::class)->validate($todo, [
            'cash_accounts' => [
                ['label' => ''],
            ],
        ]);
    }

    #[Test]
    public function executeはプライベート現金を登録してtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-01 13:30:00');

        try {
            app(PrivateCashTodoHandler::class)->execute($todo, [
                'cash_accounts' => [
                    ['label' => '普段の財布'],
                    ['label' => '自宅保管の現金'],
                ],
            ], $user);
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();
        $ownerLoanAccount = $businessUnit->getAccountByName('事業主借');

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-01 13:30:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerLoanAccount?->id,
            'name' => '普段の財布',
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerLoanAccount?->id,
            'name' => '自宅保管の現金',
        ]);
    }

    #[Test]
    public function executeは権限のないユーザーを拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
            'status' => Todo::STATUS_PENDING,
        ]);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この Todo を実行する権限がありません。');

        app(PrivateCashTodoHandler::class)->execute($todo, [
            'cash_accounts' => [
                ['label' => '普段の財布'],
            ],
        ], $otherUser);
    }
}
