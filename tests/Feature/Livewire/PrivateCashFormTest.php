<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Forms\PrivateCashForm;
use App\Models\Todo;
use App\Models\User;
use App\Services\PrivateCashRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivateCashFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function todoモードで専用フォームを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => 'プライベート現金の登録',
            'body' => 'プライベート現金を**補助科目**として登録します。',
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($user)
            ->test(PrivateCashForm::class, ['todo' => $todo])
            ->assertSee('プライベート現金の登録')
            ->assertSee('現金の名前')
            ->assertSee('現金を追加')
            ->assertSee('登録しない')
            ->assertSee('プライベート現金の管理場所を登録する')
            ->assertSee('後で追加する場合は、サイドメニューの[入出金の管理場所]から追加できます。');
    }

    #[Test]
    public function todoモードで登録するとtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-01 13:30:00');

        try {
            Livewire::actingAs($user)
                ->test(PrivateCashForm::class, ['todo' => $todo])
                ->set('inputs.cash_accounts.0.label', '普段の財布')
                ->call('submit')
                ->assertRedirect(route('dashboard'));
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-01 13:30:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('事業主借')?->id,
            'name' => '普段の財布',
        ]);
    }

    #[Test]
    public function 登録時に現金名をtrimして保存する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'trim確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(PrivateCashForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', '  普段の財布  ')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('事業主借')?->id,
            'name' => '普段の財布',
        ]);
    }

    #[Test]
    public function 空の現金名はバリデーションエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'バリデーション確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(PrivateCashForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', '   ')
            ->call('submit')
            ->assertHasErrors([
                'inputs.cash_accounts.0.label',
            ]);
    }

    #[Test]
    public function 複数行の空の現金名にまとめてバリデーションエラーを出す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '複数行バリデーション確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(PrivateCashForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts', [
                ['label' => '   '],
                ['label' => '   '],
            ])
            ->call('submit')
            ->assertHasErrors([
                'inputs.cash_accounts.0.label',
                'inputs.cash_accounts.1.label',
            ]);
    }

    #[Test]
    public function 権限のないユーザーはtodoモードで登録できない(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '権限確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($otherUser)
            ->test(PrivateCashForm::class, ['todo' => $todo])
            ->set('inputs.cash_accounts.0.label', '普段の財布')
            ->call('submit')
            ->assertSet('errorMessage', 'この事業体にプライベート現金を登録する権限がありません。');

        $todo->refresh();

        $this->assertSame(Todo::STATUS_PENDING, $todo->status);
        $this->assertDatabaseMissing('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('事業主借')?->id,
            'name' => '普段の財布',
        ]);
    }

    #[Test]
    public function 既存の現金名と重複する場合はエラーメッセージを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '重複確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        app(PrivateCashRegistrationService::class)->register($businessUnit, [
            ['label' => '普段の財布'],
        ], $user);

        Livewire::actingAs($user)
            ->test(PrivateCashForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.cash_accounts.0.label', '普段の財布')
            ->call('submit')
            ->assertSet('errorMessage', '同名のプライベート現金はすでに登録されています。');

        $this->assertSame(1, $businessUnit->getAccountByName('事業主借')?->subAccounts()
            ->where('name', '普段の財布')
            ->count());
    }

    #[Test]
    public function ページモードで登録済み名称を表示して登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金ページ事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        app(PrivateCashRegistrationService::class)->register($businessUnit, [
            ['label' => '既存の財布'],
        ], $user);

        Livewire::actingAs($user)
            ->test(PrivateCashForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->assertSee('既存の財布')
            ->set('inputs.cash_accounts.0.label', '新しい財布')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('プライベート現金 を登録しました。')
            ->assertSet('inputs.cash_accounts.0.label', '');

        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $businessUnit->getAccountByName('事業主借')?->id,
            'name' => '新しい財布',
        ]);
    }
}
