<?php

namespace Tests\Feature\Livewire\Counterparties;

use App\Livewire\Counterparties\Manage;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionRegistrar;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ManageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 取引相手を新規登録できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->set('form.name', '株式会社サンプル')
            ->set('form.registration_number', 'T1234567890123')
            ->set('form.qualification_status', Counterparty::QUALIFICATION_STATUS_QUALIFIED)
            ->set('form.notes', 'テストメモ')
            ->call('create')
            ->assertHasNoErrors()
            ->assertSee(__('counterparties.notices.created'));

        $counterparty = $unit->counterparties()->firstOrFail();

        $this->assertSame('株式会社サンプル', $counterparty->name);
        $this->assertSame('T1234567890123', $counterparty->registration_number);
        $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $counterparty->qualification_status);
        $this->assertSame('テストメモ', $counterparty->notes);
        $this->assertSame(1, $counterparty->qualificationEvents()->count());
    }

    #[Test]
    public function 同じ名前の取引相手は登録できない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'かぶり相手',
        ]);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->set('form.name', 'かぶり相手')
            ->call('create')
            ->assertHasErrors('form.name');

        $this->assertSame(1, $unit->counterparties()->where('name', 'かぶり相手')->count());
    }

    #[Test]
    public function 取引相手を編集して更新できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '旧名称',
            'registration_number' => null,
            'notes' => null,
        ]);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->call('edit', $counterparty->id)
            ->assertSet('editingId', $counterparty->id)
            ->set('editForm.name', '新名称')
            ->set('editForm.registration_number', 'T9999999999999')
            ->set('editForm.qualification_status', Counterparty::QUALIFICATION_STATUS_QUALIFIED)
            ->set('editForm.notes', '更新後')
            ->call('update')
            ->assertHasNoErrors()
            ->assertSet('editingId', null)
            ->assertSee(__('counterparties.notices.updated'));

        $counterparty->refresh();

        $this->assertSame('新名称', $counterparty->name);
        $this->assertSame('T9999999999999', $counterparty->registration_number);
        $this->assertSame('更新後', $counterparty->notes);
        $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $counterparty->qualification_status);
        $this->assertGreaterThanOrEqual(2, $counterparty->qualificationEvents()->count());
    }

    #[Test]
    public function 取引相手を削除できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
        ]);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->call('delete', $counterparty->id)
            ->assertSee(__('counterparties.notices.deleted'));

        $this->assertDatabaseMissing('counterparties', ['id' => $counterparty->id]);
    }

    #[Test]
    public function 適格判定を確定後にunknownには戻せない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $counterparty = Counterparty::factory()->qualified()->create([
            'business_unit_id' => $unit->id,
        ]);

        $eventsBefore = $counterparty->qualificationEvents()->count();

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->call('edit', $counterparty->id)
            ->set('editForm.qualification_status', Counterparty::QUALIFICATION_STATUS_UNKNOWN)
            ->call('update')
            ->assertHasErrors('editForm.qualification_status')
            ->assertSet('editingId', $counterparty->id);

        $counterparty->refresh();

        $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $counterparty->qualification_status);
        $this->assertSame($eventsBefore, $counterparty->qualificationEvents()->count());
    }

    #[Test]
    public function 登録番号は正規化されて保存される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->set('form.name', '正規化テスト')
            ->set('form.registration_number', ' t1234567890123 ')
            ->call('create')
            ->assertHasNoErrors();

        $counterparty = $unit->counterparties()->firstOrFail();

        $this->assertSame('T1234567890123', $counterparty->registration_number);
    }

    #[Test]
    public function 登録番号が13桁のみでも_tを補って保存される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->set('form.name', '桁だけテスト')
            ->set('form.registration_number', '9876543210987')
            ->call('create')
            ->assertHasNoErrors();

        $counterparty = $unit->counterparties()->firstOrFail();

        $this->assertSame('T9876543210987', $counterparty->registration_number);
    }

    #[Test]
    public function 不正な登録番号は拒否される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->set('form.name', '不正フォーマット')
            ->set('form.registration_number', 'ABC123')
            ->call('create')
            ->assertHasErrors('form.registration_number');

        $this->assertSame(0, $unit->counterparties()->count());
    }

    #[Test]
    public function 編集時にも不正な登録番号は拒否される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'registration_number' => 'T1111111111111',
        ]);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->call('edit', $counterparty->id)
            ->set('editForm.registration_number', 'not-a-number')
            ->call('update')
            ->assertHasErrors('editForm.registration_number');

        $this->assertSame('T1111111111111', $counterparty->refresh()->registration_number);
    }

    #[Test]
    public function 利用状況の取引件数はactiveかつ実現済みのみを数える(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => 'カウント対象',
        ]);

        Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $counterparty->id,
            'is_active' => true,
            'is_planned' => false,
        ]);

        Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $counterparty->id,
            'is_active' => false,
            'is_planned' => false,
        ]);

        Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $counterparty->id,
            'is_active' => true,
            'is_planned' => true,
        ]);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->assertSee(__('counterparties.list.usage_summary', [
                'transactions' => 1,
                'plans' => 0,
            ]));
    }

    #[Test]
    public function 取引相手ごとの取引一覧を展開できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        $target = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '見たい相手',
        ]);

        $other = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '別の相手',
        ]);

        $cashSubAccountId = $unit->getAccountByName('現金')->subAccounts()->firstOrFail()->id;
        $salesSubAccountId = $unit->getAccountByName('売上高')->subAccounts()->firstOrFail()->id;

        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2026-03-15',
            'description' => '対象の売上',
            'counterparty_id' => $target->id,
        ], [
            ['sub_account_id' => $cashSubAccountId, 'type' => 'debit', 'net_amount' => 33000, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
            ['sub_account_id' => $salesSubAccountId, 'type' => 'credit', 'net_amount' => 33000, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
        ], $user);

        $registrar->register($fiscalYear, [
            'date' => '2026-04-01',
            'description' => '別相手の売上',
            'counterparty_id' => $other->id,
        ], [
            ['sub_account_id' => $cashSubAccountId, 'type' => 'debit', 'net_amount' => 99999, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
            ['sub_account_id' => $salesSubAccountId, 'type' => 'credit', 'net_amount' => 99999, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
        ], $user);

        Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $target->id,
            'is_active' => false,
            'is_planned' => false,
            'description' => '取消された取引',
        ]);

        Transaction::factory()->create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $target->id,
            'is_active' => true,
            'is_planned' => true,
            'description' => '未実現の予定',
        ]);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->call('viewTransactions', $target->id)
            ->assertSet('viewingTransactionsIds', [$target->id])
            ->assertSee('対象の売上')
            ->assertSee('33,000')
            ->assertDontSee('別相手の売上')
            ->assertDontSee('99,999')
            ->assertDontSee('取消された取引')
            ->assertDontSee('未実現の予定')
            ->call('closeTransactions', $target->id)
            ->assertSet('viewingTransactionsIds', []);
    }

    #[Test]
    public function 複数の取引相手を同時に展開できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        $first = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '一番手',
        ]);

        $second = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '二番手',
        ]);

        $cashSubAccountId = $unit->getAccountByName('現金')->subAccounts()->firstOrFail()->id;
        $salesSubAccountId = $unit->getAccountByName('売上高')->subAccounts()->firstOrFail()->id;
        $registrar = new TransactionRegistrar;

        $registrar->register($fiscalYear, [
            'date' => '2026-05-01',
            'description' => '一番手の売上',
            'counterparty_id' => $first->id,
        ], [
            ['sub_account_id' => $cashSubAccountId, 'type' => 'debit', 'net_amount' => 11111, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
            ['sub_account_id' => $salesSubAccountId, 'type' => 'credit', 'net_amount' => 11111, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
        ], $user);

        $registrar->register($fiscalYear, [
            'date' => '2026-05-02',
            'description' => '二番手の売上',
            'counterparty_id' => $second->id,
        ], [
            ['sub_account_id' => $cashSubAccountId, 'type' => 'debit', 'net_amount' => 22222, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
            ['sub_account_id' => $salesSubAccountId, 'type' => 'credit', 'net_amount' => 22222, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
        ], $user);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->call('viewTransactions', $first->id)
            ->call('viewTransactions', $second->id)
            ->assertSet('viewingTransactionsIds', [$first->id, $second->id])
            ->assertSee('一番手の売上')
            ->assertSee('11,111')
            ->assertSee('二番手の売上')
            ->assertSee('22,222')
            ->call('closeTransactions', $first->id)
            ->assertSet('viewingTransactionsIds', [$second->id])
            ->assertDontSee('一番手の売上')
            ->assertSee('二番手の売上');
    }

    #[Test]
    public function 取引一覧は当該年度のみを対象とする(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $olderYear = $unit->createFiscalYear(2025, $user);
        $currentYear = $unit->createFiscalYear(2026, $user);
        $unit->setCurrentFiscalYear($currentYear, $user);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'name' => '年度対象',
        ]);

        $cashSubAccountId = $unit->getAccountByName('現金')->subAccounts()->firstOrFail()->id;
        $salesSubAccountId = $unit->getAccountByName('売上高')->subAccounts()->firstOrFail()->id;

        $registrar = new TransactionRegistrar;

        $registrar->register($currentYear, [
            'date' => '2026-06-01',
            'description' => '当年度の売上',
            'counterparty_id' => $counterparty->id,
        ], [
            ['sub_account_id' => $cashSubAccountId, 'type' => 'debit', 'net_amount' => 12345, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
            ['sub_account_id' => $salesSubAccountId, 'type' => 'credit', 'net_amount' => 12345, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
        ], $user);

        $registrar->register($olderYear, [
            'date' => '2025-06-01',
            'description' => '前年度の売上',
            'counterparty_id' => $counterparty->id,
        ], [
            ['sub_account_id' => $cashSubAccountId, 'type' => 'debit', 'net_amount' => 55555, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
            ['sub_account_id' => $salesSubAccountId, 'type' => 'credit', 'net_amount' => 55555, 'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE],
        ], $user);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->assertSee(__('counterparties.list.usage_summary', [
                'transactions' => 1,
                'plans' => 0,
            ]))
            ->call('viewTransactions', $counterparty->id)
            ->assertSee('当年度の売上')
            ->assertSee('12,345')
            ->assertDontSee('前年度の売上')
            ->assertDontSee('55,555');
    }

    #[Test]
    public function 他業務単位の取引相手の取引は覗けない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '自分の単位']);
        $unit->createFiscalYear(2026, $user);

        $otherUser = User::factory()->create();
        $otherUnit = $otherUser->createBusinessUnitWithDefaults(['name' => '他人の単位']);

        $otherCounterparty = Counterparty::factory()->create([
            'business_unit_id' => $otherUnit->id,
        ]);

        $this->actingAs($user);

        $this->expectException(ModelNotFoundException::class);

        Livewire::test(Manage::class)
            ->call('viewTransactions', $otherCounterparty->id);
    }

    #[Test]
    public function 他業務単位の取引相手は操作できない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '自分の単位']);
        $unit->createFiscalYear(2026, $user);

        $otherUser = User::factory()->create();
        $otherUnit = $otherUser->createBusinessUnitWithDefaults(['name' => '他人の単位']);

        $otherCounterparty = Counterparty::factory()->create([
            'business_unit_id' => $otherUnit->id,
        ]);

        $this->actingAs($user);

        $this->expectException(ModelNotFoundException::class);

        Livewire::test(Manage::class)
            ->call('edit', $otherCounterparty->id);
    }
}
