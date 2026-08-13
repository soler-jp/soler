<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Forms\PrivateBankAccountForm;
use App\Models\BankAccount;
use App\Models\Todo;
use App\Models\User;
use App\Services\PrivateBankAccountRegistrationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivateBankAccountFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function todoモードで専用フォームを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => 'プライベート中心の口座の登録',
            'body' => 'プライベート口座を**補助科目**として登録します。',
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($user)
            ->test(PrivateBankAccountForm::class, ['todo' => $todo])
            ->assertSee('プライベート中心の口座の登録')
            ->assertSeeHtml('<strong>補助科目</strong>')
            ->assertSee('事業の経費を、この口座から引き落として支払うことがある場合に登録します。')
            ->assertSee('同じ銀行に複数の口座を持つ場合は')
            ->assertSee('銀行名')
            ->assertSee('口座を追加')
            ->assertSee('登録しない')
            ->assertSee('銀行口座を登録する')
            ->assertSee('後で追加する場合は、サイドメニューの[銀行口座]から追加できます。');
    }

    #[Test]
    public function todoモードで登録するとtodoを完了する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-01 13:00:00');

        try {
            Livewire::actingAs($user)
                ->test(PrivateBankAccountForm::class, ['todo' => $todo])
                ->set('inputs.bank_accounts.0.label', '家計口座(1234)')
                ->call('submit')
                ->assertRedirect(route('dashboard'));
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-01 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => '家計口座(1234)',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
    }

    #[Test]
    public function 登録時に銀行口座名をtrimして保存する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'trim確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(PrivateBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts.0.label', '  ひかり青空銀行(1234)  ')
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行(1234)',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
    }

    #[Test]
    public function 空の銀行口座名はバリデーションエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'バリデーション確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(PrivateBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts.0.label', '   ')
            ->call('submit')
            ->assertHasErrors([
                'inputs.bank_accounts.0.label',
            ]);
    }

    #[Test]
    public function 複数行の空の銀行口座名にまとめてバリデーションエラーを出す(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '複数行バリデーション確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(PrivateBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts', [
                ['label' => '   '],
                ['label' => '   '],
            ])
            ->call('submit')
            ->assertHasErrors([
                'inputs.bank_accounts.0.label',
                'inputs.bank_accounts.1.label',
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
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($otherUser)
            ->test(PrivateBankAccountForm::class, ['todo' => $todo])
            ->set('inputs.bank_accounts.0.label', '家計口座(1234)')
            ->call('submit')
            ->assertSet('errorMessage', 'この事業体にプライベート口座を登録する権限がありません。');

        $todo->refresh();

        $this->assertSame(Todo::STATUS_PENDING, $todo->status);
        $this->assertDatabaseMissing('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => '家計口座(1234)',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
    }

    #[Test]
    public function 既存の銀行口座名と重複する場合はエラーメッセージを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '重複確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        app(PrivateBankAccountRegistrationService::class)->register($businessUnit, [
            ['label' => '家計口座(1234)'],
        ], $user);

        Livewire::actingAs($user)
            ->test(PrivateBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts.0.label', '家計口座(1234)')
            ->call('submit')
            ->assertSet('errorMessage', '同名の銀行口座はすでに登録されています。');

        $this->assertSame(1, $businessUnit->bankAccounts()
            ->where('ownership_type', BankAccount::OWNERSHIP_TYPE_PERSONAL)
            ->where('name', '家計口座(1234)')
            ->count());
    }

    #[Test]
    public function ページモードで登録済み名称を表示して登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座ページ事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        app(PrivateBankAccountRegistrationService::class)->register($businessUnit, [
            ['label' => '既存の家計口座'],
        ], $user);

        Livewire::actingAs($user)
            ->test(PrivateBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->assertSee('既存の家計口座')
            ->set('inputs.bank_accounts.0.label', '新しい家計口座')
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('プライベート銀行口座 を登録しました。')
            ->assertSet('inputs.bank_accounts.0.label', '');

        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => '新しい家計口座',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
    }
}
