<?php

namespace Tests\Feature\Projects;

use App\Livewire\Projects\Manage;
use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Project;
use App\Models\Transaction;
use App\Models\User;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ManageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 取引実績のないcounterpartyはdefaultで表示される(): void
    {
        [$user, $unit] = $this->setupUnit();
        $unused = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => '未使用取引先']);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->assertSee($unused->name);
    }

    #[Test]
    public function 売上メインのcounterpartyはdefaultで表示される(): void
    {
        [$user, $unit, $fiscalYear] = $this->setupUnit();
        $revenue = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => '売上メイン']);
        $this->createTransaction($unit, $fiscalYear, $revenue, $user, Transaction::KIND_REVENUE);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->assertSee($revenue->name);
    }

    #[Test]
    public function 支払メインのcounterpartyはexpandしないと表示されない(): void
    {
        [$user, $unit, $fiscalYear] = $this->setupUnit();
        $payout = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => '支払メイン取引先']);
        $this->createTransaction($unit, $fiscalYear, $payout, $user, Transaction::KIND_EXPENSE);

        $component = Livewire::actingAs($user)
            ->test(Manage::class)
            ->assertSet('showPayoutCounterparties', false)
            ->assertDontSee($payout->name);

        $component->call('togglePayoutCounterpartiesExpanded')
            ->assertSet('showPayoutCounterparties', true)
            ->assertSee($payout->name);
    }

    #[Test]
    public function select_counterpartyでcounterparty_idがセットされる(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->assertSet('counterpartyId', null)
            ->call('selectCounterparty', $cp->id)
            ->assertSet('counterpartyId', $cp->id);
    }

    #[Test]
    public function saveで新規プロジェクトを作成できる(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->set('name', '案件A')
            ->call('selectCounterparty', $cp->id)
            ->set('notes', 'メモ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('projects', [
            'business_unit_id' => $unit->id,
            'counterparty_id' => $cp->id,
            'name' => '案件A',
            'notes' => 'メモ',
        ]);
    }

    #[Test]
    public function saveでnameが空だとバリデーションエラーになる(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->set('name', '')
            ->call('selectCounterparty', $cp->id)
            ->call('save')
            ->assertHasErrors(['name' => 'required']);
    }

    #[Test]
    public function saveでcounterparty_id未選択ならバリデーションエラーになる(): void
    {
        [$user, $unit] = $this->setupUnit();

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->set('name', '案件A')
            ->call('save')
            ->assertHasErrors(['counterpartyId' => 'required']);
    }

    #[Test]
    public function editで対象プロジェクトの状態を読み込む(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $cp->id,
            'name' => '既存案件',
            'notes' => '既存メモ',
        ]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->call('edit', $project->id)
            ->assertSet('editingId', $project->id)
            ->assertSet('name', '既存案件')
            ->assertSet('counterpartyId', $cp->id)
            ->assertSet('notes', '既存メモ');
    }

    #[Test]
    public function editで対象counterpartyが支払メインなら自動的にexpandされる(): void
    {
        [$user, $unit, $fiscalYear] = $this->setupUnit();
        $payout = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => '支払メイン']);
        $this->createTransaction($unit, $fiscalYear, $payout, $user, Transaction::KIND_EXPENSE);
        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $payout->id,
        ]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->assertSet('showPayoutCounterparties', false)
            ->call('edit', $project->id)
            ->assertSet('showPayoutCounterparties', true)
            ->assertSee($payout->name);
    }

    #[Test]
    public function editで対象counterpartyが売上メインならexpandは維持される(): void
    {
        [$user, $unit, $fiscalYear] = $this->setupUnit();
        $revenue = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => '売上メイン']);
        $this->createTransaction($unit, $fiscalYear, $revenue, $user, Transaction::KIND_REVENUE);
        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $revenue->id,
        ]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->call('edit', $project->id)
            ->assertSet('showPayoutCounterparties', false);
    }

    #[Test]
    public function cancelで編集状態とexpand状態がリセットされる(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $cp->id,
            'name' => '編集対象',
        ]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->call('edit', $project->id)
            ->set('showPayoutCounterparties', true)
            ->call('cancel')
            ->assertSet('editingId', null)
            ->assertSet('name', '')
            ->assertSet('counterpartyId', null)
            ->assertSet('notes', '')
            ->assertSet('showPayoutCounterparties', false);
    }

    #[Test]
    public function deleteでプロジェクトを削除できる(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $cp->id,
        ]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->call('delete', $project->id);

        $this->assertDatabaseMissing('projects', ['id' => $project->id]);
    }

    #[Test]
    public function mixedのcounterpartyはdefaultで表示される(): void
    {
        [$user, $unit, $fiscalYear] = $this->setupUnit();
        $mixed = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => '混在取引先']);
        // revenue 1件 + expense 1件 = mixed
        $this->createTransaction($unit, $fiscalYear, $mixed, $user, Transaction::KIND_REVENUE);
        $this->createTransaction($unit, $fiscalYear, $mixed, $user, Transaction::KIND_EXPENSE);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->assertSet('showPayoutCounterparties', false)
            ->assertSee($mixed->name);
    }

    #[Test]
    public function saveで他事業体のcounterparty_idを指定するとバリデーションエラーになる(): void
    {
        [$user, $unit] = $this->setupUnit();
        [, $otherUnit] = $this->setupUnit();
        $otherCp = Counterparty::factory()->create(['business_unit_id' => $otherUnit->id]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->set('name', '案件A')
            ->call('selectCounterparty', $otherCp->id)
            ->call('save')
            ->assertHasErrors(['counterpartyId']);

        $this->assertDatabaseMissing('projects', [
            'business_unit_id' => $unit->id,
            'counterparty_id' => $otherCp->id,
        ]);
    }

    #[Test]
    public function saveで同一_b_u内の重複プロジェクト名はバリデーションエラーになる(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $cp->id,
            'name' => '既存案件',
        ]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->set('name', '既存案件')
            ->call('selectCounterparty', $cp->id)
            ->call('save')
            ->assertHasErrors(['name']);
    }

    #[Test]
    public function saveで別_b_uに同名プロジェクトがあっても登録できる(): void
    {
        [$user, $unit] = $this->setupUnit();
        [$otherUser, $otherUnit] = $this->setupUnit();
        $otherCp = Counterparty::factory()->create(['business_unit_id' => $otherUnit->id]);
        Project::factory()->create([
            'business_unit_id' => $otherUnit->id,
            'counterparty_id' => $otherCp->id,
            'name' => '共通案件名',
        ]);
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->set('name', '共通案件名')
            ->call('selectCounterparty', $cp->id)
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('projects', [
            'business_unit_id' => $unit->id,
            'name' => '共通案件名',
        ]);
    }

    #[Test]
    public function editで自身の名前を変えずに保存できる(): void
    {
        [$user, $unit] = $this->setupUnit();
        $cp = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $project = Project::factory()->create([
            'business_unit_id' => $unit->id,
            'counterparty_id' => $cp->id,
            'name' => '編集対象',
        ]);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->call('edit', $project->id)
            ->set('notes', '更新メモ')
            ->call('save')
            ->assertHasNoErrors();

        $this->assertDatabaseHas('projects', [
            'id' => $project->id,
            'name' => '編集対象',
            'notes' => '更新メモ',
        ]);
    }

    #[Test]
    public function 他事業体のプロジェクトはeditで取得できない(): void
    {
        [$user] = $this->setupUnit();
        [, $otherUnit] = $this->setupUnit();
        $otherCp = Counterparty::factory()->create(['business_unit_id' => $otherUnit->id]);
        $otherProject = Project::factory()->create([
            'business_unit_id' => $otherUnit->id,
            'counterparty_id' => $otherCp->id,
        ]);

        // 別 BU の project は selectedBusinessUnit の scope に存在しない → 404 (findOrFail)
        $this->expectException(ModelNotFoundException::class);

        Livewire::actingAs($user)
            ->test(Manage::class)
            ->call('edit', $otherProject->id);
    }

    /**
     * @return array{0: User, 1: BusinessUnit, 2: FiscalYear}
     */
    private function setupUnit(): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'Manageテスト事業体_'.uniqid()]);
        $fiscalYear = $unit->createFiscalYear(2025, $user)->refresh();

        return [$user, $unit, $fiscalYear];
    }

    private function createTransaction(BusinessUnit $unit, FiscalYear $fiscalYear, Counterparty $counterparty, User $user, string $kind): Transaction
    {
        $transaction = Transaction::create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $counterparty->id,
            'date' => '2025-06-24',
            'description' => 'Manage テスト取引',
            'created_by' => $user->id,
        ]);

        $entries = match ($kind) {
            Transaction::KIND_REVENUE => [
                ['現金', '現金', JournalEntry::TYPE_DEBIT, 10000],
                ['売上高', '売上高', JournalEntry::TYPE_CREDIT, 10000],
            ],
            Transaction::KIND_EXPENSE => [
                ['通信費', '通信費', JournalEntry::TYPE_DEBIT, 5000],
                ['現金', '現金', JournalEntry::TYPE_CREDIT, 5000],
            ],
        };

        foreach ($entries as [$accountName, $subAccountName, $type, $amount]) {
            $subAccount = $unit->getSubAccountByName($accountName, $subAccountName);
            $transaction->journalEntries()->create([
                'account_id' => $subAccount->account_id,
                'sub_account_id' => $subAccount->id,
                'type' => $type,
                'net_amount' => $amount,
                'tax_amount' => 0,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
                'is_effective' => true,
            ]);
        }

        return $transaction;
    }
}
