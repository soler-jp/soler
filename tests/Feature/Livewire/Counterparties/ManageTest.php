<?php

namespace Tests\Feature\Livewire\Counterparties;

use App\Livewire\Counterparties\Manage;
use App\Models\Counterparty;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use App\Services\TransactionRegistrar;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ManageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 取引相手を編集して更新できる(): void
    {
        Carbon::setTestNow('2026-08-25 09:00:00');

        try {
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
                ->set('editForm.qualification_history.0.qualification_status', Counterparty::QUALIFICATION_STATUS_QUALIFIED)
                ->set('editForm.qualification_history.0.effective_from', '2026-04-01')
                ->set('editForm.notes', '更新後')
                ->call('update')
                ->assertHasNoErrors()
                ->assertSet('editingId', null)
                ->assertSee(__('counterparties.notices.updated'))
                ->assertSee(__('counterparties.list.history_item', [
                    'from' => '2026-04-01',
                    'to' => __('counterparties.list.history_open_end'),
                    'status' => __('counterparties.qualification_status.'.Counterparty::QUALIFICATION_STATUS_QUALIFIED),
                ]));

            $counterparty->refresh();

            $this->assertSame('新名称', $counterparty->name);
            $this->assertSame('T9999999999999', $counterparty->registration_number);
            $this->assertSame('更新後', $counterparty->notes);
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $counterparty->qualification_status);
            $this->assertSame(2, $counterparty->qualificationEvents()->count());
            $this->assertSame(
                '2026-04-01',
                $counterparty->qualificationEvents()
                    ->where('qualification_status', Counterparty::QUALIFICATION_STATUS_QUALIFIED)
                    ->latest('id')
                    ->firstOrFail()
                    ->effective_from
                    ->toDateString(),
            );
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 未確定の取引相手は履歴なしで編集を開始できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '取引相手管理']);
        $unit->createFiscalYear(2026, $user);

        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $unit->id,
            'qualification_status' => Counterparty::QUALIFICATION_STATUS_UNKNOWN,
        ]);

        $this->actingAs($user);

        Livewire::test(Manage::class)
            ->call('edit', $counterparty->id)
            ->assertSet('editForm.qualification_history', [])
            ->set('editForm.name', '未確定の相手')
            ->call('update')
            ->assertHasNoErrors();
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
        Carbon::setTestNow('2026-08-25 09:00:00');

        try {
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
                ->set('editForm.qualification_history', [])
                ->call('update')
                ->assertHasErrors('editForm.qualification_history')
                ->assertSet('editingId', $counterparty->id);

            $counterparty->refresh();

            $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $counterparty->qualification_status);
            $this->assertSame($eventsBefore, $counterparty->qualificationEvents()->count());
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function 複数期間の適格判定履歴を更新できる(): void
    {
        Carbon::setTestNow('2026-08-25 09:00:00');

        try {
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
                ->assertSet('editForm.qualification_history.0.qualification_status', Counterparty::QUALIFICATION_STATUS_QUALIFIED)
                ->set('editForm.qualification_history.0.effective_from', '2026-01-01')
                ->call('addQualificationHistoryRow')
                ->set('editForm.qualification_history.1.qualification_status', Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED)
                ->set('editForm.qualification_history.1.effective_from', '2026-10-01')
                ->call('update')
                ->assertHasNoErrors()
                ->assertSee(__('counterparties.list.history_item', [
                    'from' => '2026-01-01',
                    'to' => '2026-09-30',
                    'status' => __('counterparties.qualification_status.'.Counterparty::QUALIFICATION_STATUS_QUALIFIED),
                ]))
                ->assertSee(__('counterparties.list.history_item', [
                    'from' => '2026-10-01',
                    'to' => __('counterparties.list.history_open_end'),
                    'status' => __('counterparties.qualification_status.'.Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED),
                ]));

            $counterparty->refresh();

            $events = $counterparty->qualificationEvents()
                ->where('qualification_status', '!=', Counterparty::QUALIFICATION_STATUS_UNKNOWN)
                ->orderBy('effective_from')
                ->get();

            $this->assertSame(Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED, $counterparty->qualification_status);
            $this->assertCount(2, $events);
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_QUALIFIED, $events->get(0)?->qualification_status);
            $this->assertSame('2026-01-01', $events->get(0)?->effective_from->toDateString());
            $this->assertSame(Counterparty::QUALIFICATION_STATUS_NON_QUALIFIED, $events->get(1)?->qualification_status);
            $this->assertSame('2026-10-01', $events->get(1)?->effective_from->toDateString());
            $this->assertSame($eventsBefore + 1, $counterparty->qualificationEvents()->count());
        } finally {
            Carbon::setTestNow();
        }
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
