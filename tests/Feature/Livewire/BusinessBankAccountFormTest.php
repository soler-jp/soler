<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Forms\BusinessBankAccountForm;
use App\Models\BankAccount;
use App\Models\JournalEntry;
use App\Models\Todo;
use App\Models\User;
use App\Services\BankAccountCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Carbon;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BusinessBankAccountFormTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function todoモードで専用フォームを表示する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用口座表示事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '事業用銀行口座の登録',
            'body' => '口座を**まとめて**登録します',
            'todo_type' => Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($user)
            ->test(BusinessBankAccountForm::class, ['todo' => $todo])
            ->assertSee('事業用銀行口座の登録')
            ->assertSeeHtml('<strong>まとめて</strong>')
            ->assertSee('2026/1/1 時点での残高を入力してください。あとで修正することもできます。1つの銀行で複数の口座がある場合は 〇〇銀行(1234) などと区別できるようにしてください。')
            ->assertSee('銀行名')
            ->assertSee('残高')
            ->assertSee('口座を追加')
            ->assertSee('登録しない')
            ->assertSee('銀行口座を登録する')
            ->assertSee('あとから追加する場合は、サイドメニューの［入出金の場所］から追加できます。');
    }

    #[Test]
    public function todoモードで登録するとtodoを完了し期首仕訳を更新する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用口座登録事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        Carbon::setTestNow('2026-08-01 13:00:00');

        try {
            Livewire::actingAs($user)
                ->test(BusinessBankAccountForm::class, ['todo' => $todo])
                ->set('inputs.bank_accounts', [
                    ['label' => 'ひかり青空銀行', 'opening_balance' => 120000],
                    ['label' => 'みらい星銀行', 'opening_balance' => 80000],
                ])
                ->call('submit')
                ->assertRedirect(route('dashboard'));
        } finally {
            Carbon::setTestNow();
        }

        $todo->refresh();
        $bankAccount = $businessUnit->getAccountByName('その他の預金');
        $capitalSubAccount = $businessUnit->getSubAccountByName('元入金', '元入金');

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertSame('2026-08-01 13:00:00', $todo->completed_at?->format('Y-m-d H:i:s'));
        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_BUSINESS,
        ]);
        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'みらい星銀行',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_BUSINESS,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $bankAccount?->id,
            'name' => 'ひかり青空銀行',
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $bankAccount?->id,
            'name' => 'みらい星銀行',
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 120000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 80000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $capitalSubAccount?->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => 200000,
        ]);
        $this->assertDatabaseHas('transactions', [
            'fiscal_year_id' => $fiscalYear->id,
            'is_opening_entry' => true,
            'is_active' => true,
        ]);
    }

    #[Test]
    public function 登録時に銀行口座名をtrimして保存する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'trim確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(BusinessBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts.0.label', '  ひかり青空銀行  ')
            ->set('inputs.bank_accounts.0.opening_balance', 0)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_BUSINESS,
        ]);
    }

    #[Test]
    public function 空の銀行口座名と不正な残高はバリデーションエラーになる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'バリデーション確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        Livewire::actingAs($user)
            ->test(BusinessBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->set('inputs.bank_accounts.0.label', '   ')
            ->set('inputs.bank_accounts.0.opening_balance', -1)
            ->call('submit')
            ->assertHasErrors([
                'inputs.bank_accounts.0.label',
                'inputs.bank_accounts.0.opening_balance',
            ]);
    }

    #[Test]
    public function ページモードで登録済み名称を表示して登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用口座ページ事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        app(BankAccountCreator::class)->create($businessUnit, '既存の事業口座', null, null, $user);

        Livewire::actingAs($user)
            ->test(BusinessBankAccountForm::class, [
                'businessUnit' => $businessUnit,
                'fiscalYear' => $fiscalYear,
            ])
            ->assertSee('既存の事業口座')
            ->set('inputs.bank_accounts.0.label', '新しい事業口座')
            ->set('inputs.bank_accounts.0.opening_balance', 150000)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('事業用銀行口座 を登録しました。')
            ->assertSet('inputs.bank_accounts.0.label', '')
            ->assertSet('inputs.bank_accounts.0.opening_balance', null);

        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => '新しい事業口座',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_BUSINESS,
        ]);
    }

    #[Test]
    public function 期首仕訳更新が失敗した場合は銀行口座作成もtodo完了もロールバックする(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'ロールバック確認事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        $openingEntry = $fiscalYear->registerOpeningEntry([
            [
                'account_name' => '現金',
                'sub_account_name' => '現金',
                'amount' => 50000,
            ],
        ], $user);

        $capitalSubAccount = $businessUnit->getSubAccountByName('元入金', '元入金');
        $openingEntry->journalEntries()->create([
            'sub_account_id' => $capitalSubAccount?->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => 1,
        ]);

        Livewire::actingAs($user)
            ->test(BusinessBankAccountForm::class, ['todo' => $todo])
            ->set('inputs.bank_accounts.0.label', 'ひかり青空銀行')
            ->set('inputs.bank_accounts.0.opening_balance', 1000)
            ->call('submit')
            ->assertSet('errorMessage', '既存の期首仕訳に貸方行が複数存在するため、銀行口座の登録を続行できません。');

        $this->assertDatabaseMissing('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行',
        ]);
        $this->assertSame(Todo::STATUS_PENDING, $todo->fresh()->status);
    }

    #[Test]
    public function todoモードで登録せずに完了できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業用口座スキップ事業体']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $todo = Todo::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'todo_type' => Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        Livewire::actingAs($user)
            ->test(BusinessBankAccountForm::class, ['todo' => $todo])
            ->call('complete')
            ->assertRedirect(route('dashboard'));

        $todo->refresh();

        $this->assertSame(Todo::STATUS_COMPLETED, $todo->status);
        $this->assertNotNull($todo->completed_at);
    }
}
