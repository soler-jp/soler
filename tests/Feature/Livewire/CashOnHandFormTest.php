<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Forms\CashOnHandForm;
use App\Models\Todo;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CashOnHandFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function todoモードで専用フォームを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用現金表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '事業用現金の管理場所を登録する',
            'body' => '現金を**まとめて**登録します',
            'due_on' => '2026-08-31',
            'todo_type' => Todo::TODO_TYPE_WIZARD_CASH_ON_HAND,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($user)
            ->test(CashOnHandForm::class, ['todo' => $todo])
            ->assertSee('期限 2026-08-31')
            ->assertSee('事業用現金の管理場所を登録する')
            ->assertSeeHtml('<strong>まとめて</strong>')
            ->assertSee('事業用の現金を管理する場所')
            ->assertSee('場所の名前')
            ->assertSee('金額')
            ->assertSee('現金を管理する場所を追加')
            ->assertSee('登録しない')
            ->assertSee('事業用現金の管理場所を登録する')
            ->assertSee('後で追加する場合は、サイドメニューの[勘定科目]から現金の補助科目を追加できます。');
    }

    #[Test]
    public function todoモードで登録するとtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用現金登録事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_CASH_ON_HAND,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-01 13:00:00');

        try {
            Livewire::actingAs($user)
                ->test(CashOnHandForm::class, ['todo' => $todo])
                ->set('inputs.cash_accounts.0.label', '  レジ現金  ')
                ->set('inputs.cash_accounts.0.opening_balance', 120000)
                ->call('submit')
                ->assertRedirect(route('dashboard'));
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-01 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('現金')?->id,
            'name' => 'レジ現金',
        ]);
        $this->assertDatabaseHas('transactions', [
            'fiscal_year_id' => $fiscalYear->id,
            'is_opening_entry' => true,
        ]);
    }

    #[Test]
    public function ページモードでも同じフォームで登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用現金ページ事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(CashOnHandForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->assertSee('事業用の現金を管理する場所')
            ->assertSee('登録済みの名称')
            ->set('inputs.cash_accounts.0.label', '  バックヤードの金庫  ')
            ->set('inputs.cash_accounts.0.opening_balance', 50000)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSet('noticeMessage', '事業用現金 を登録しました。')
            ->assertSet('inputs.cash_accounts.0.label', '');

        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('現金')?->id,
            'name' => 'バックヤードの金庫',
        ]);
        $this->assertDatabaseHas('transactions', [
            'fiscal_year_id' => $fiscalYear->id,
            'is_opening_entry' => true,
        ]);
    }

    #[Test]
    public function 表示名はtrimされ必須と金額のバリデーションが効く(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用現金バリデーション事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(CashOnHandForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', '  レジ現金  ')
            ->set('inputs.cash_accounts.0.opening_balance', 1000)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('現金')?->id,
            'name' => 'レジ現金',
        ]);

        Livewire::actingAs($user)
            ->test(CashOnHandForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', '   ')
            ->set('inputs.cash_accounts.0.opening_balance', '')
            ->call('submit')
            ->assertHasErrors([
                'inputs.cash_accounts.0.label',
                'inputs.cash_accounts.0.opening_balance',
            ]);
    }

    #[Test]
    public function opening_balanceの負値は拒否される(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用現金金額バリデーション事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(CashOnHandForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', 'レジ現金')
            ->set('inputs.cash_accounts.0.opening_balance', -1)
            ->call('submit')
            ->assertHasErrors([
                'inputs.cash_accounts.0.opening_balance',
            ]);
    }

    #[Test]
    public function 権限のないユーザーを拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用現金権限事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($otherUser)
            ->test(CashOnHandForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->assertForbidden();
    }
}
