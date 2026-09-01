<?php

namespace Tests\Feature\Livewire\SolerUi\TransactionEntry\RevenueForm;

use App\Livewire\SolerUi\TransactionEntry\RevenueForm\Weekly;
use App\Models\JournalEntry;
use App\Models\User;
use App\Setup\Initializers\GeneralBusinessInitializer;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WeeklyTest extends TestCase
{
    use RefreshDatabase;

    protected function initializeUnit(User $user, string $name = '週次売上テスト事業体', bool $isTaxable = true)
    {
        return (new GeneralBusinessInitializer)->initialize($user, [
            'name' => $name,
            'type' => 'general',
            'year' => 2025,
            'is_taxable' => $isTaxable,
            'is_tax_exclusive' => false,
            'cash_balance' => null,
            'bank_accounts' => [],
            'fixed_assets' => [],
            'recurring_templates' => [],
        ]);
    }

    #[Test]
    public function ダッシュボードで週次一括入力コンポーネントを表示できる(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user);

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertOk()
            ->assertSeeLivewire(Weekly::class);
    }

    #[Test]
    public function 売上一覧ページには週次一括入力コンポーネントを表示しない(): void
    {
        $user = User::factory()->create();
        $this->initializeUnit($user);

        $this->actingAs($user)
            ->get(route('transactions.revenues'))
            ->assertOk()
            ->assertDontSeeLivewire(Weekly::class);
    }

    #[Test]
    public function 一週間分の複数売上をまとめて登録できる(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        $cashSub = $unit->getAccountByName('現金')->subAccounts()->firstOrFail();
        $bankSub = $unit->getAccountByName('その他の預金')->subAccounts()->firstOrFail();
        $revenueSub = $unit->getAccountByName('売上高')->subAccounts()->firstOrFail();

        Livewire::actingAs($user)
            ->test(Weekly::class)
            ->set('week_start_date', '2025-08-25')
            ->set('default_receipt_sub_account_id', $cashSub->id)
            ->set('default_note', '店頭売上')
            ->call('addEntry', 0)
            ->set('days.0.entries.0.receipt_sub_account_id', $cashSub->id)
            ->set('days.0.entries.0.amount_8', 1080)
            ->set('days.0.entries.1.receipt_sub_account_id', $bankSub->id)
            ->set('days.0.entries.1.amount_10', 2200)
            ->set('days.0.entries.1.note', 'レジB売上')
            ->set('days.1.entries.0.amount_10', 3300)
            ->call('submit')
            ->assertHasNoErrors()
            ->assertSee('3 件の売上を登録しました');

        $this->assertDatabaseCount('transactions', 3);

        $this->assertDatabaseHas('transactions', [
            'date' => '2025-08-25 00:00:00',
            'description' => '店頭売上',
        ]);

        $this->assertDatabaseHas('transactions', [
            'date' => '2025-08-25 00:00:00',
            'description' => 'レジB売上',
        ]);

        $this->assertDatabaseHas('transactions', [
            'date' => '2025-08-26 00:00:00',
            'description' => '店頭売上',
        ]);

        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $revenueSub->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => 1000,
            'tax_amount' => 80,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_8,
        ]);

        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $revenueSub->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => 2000,
            'tax_amount' => 200,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
        ]);

        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $cashSub->id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 1080,
            'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);

        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $bankSub->id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 2200,
            'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
        ]);
    }

    #[Test]
    public function 同じ週に登録済みの売上をコンポーネント上に表示する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        $cashSub = $unit->getAccountByName('現金')->subAccounts()->firstOrFail();

        Livewire::actingAs($user)
            ->test(Weekly::class)
            ->set('week_start_date', '2025-08-25')
            ->set('default_receipt_sub_account_id', $cashSub->id)
            ->set('days.2.entries.0.amount_10', 5500)
            ->set('days.2.entries.0.note', '既存売上サンプル')
            ->call('submit')
            ->assertHasNoErrors();

        Livewire::actingAs($user)
            ->test(Weekly::class)
            ->set('week_start_date', '2025-08-25')
            ->assertSee('既存売上サンプル')
            ->assertSee('登録済')
            ->assertSee('5,500');
    }

    #[Test]
    public function 売上勘定科目が未設定なら登録前にエラーを表示する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        $cashSub = $unit->getAccountByName('現金')->subAccounts()->firstOrFail();

        Livewire::actingAs($user)
            ->test(Weekly::class)
            ->set('week_start_date', '2025-08-25')
            ->set('default_receipt_sub_account_id', $cashSub->id)
            ->set('revenue_sub_account_id', null)
            ->set('days.0.entries.0.amount_10', 1000)
            ->call('submit')
            ->assertHasErrors(['days']);

        $this->assertDatabaseCount('transactions', 0);
    }

    #[Test]
    public function 金額が空の行は登録対象から自動で除外する(): void
    {
        $user = User::factory()->create();
        $unit = $this->initializeUnit($user);

        $cashSub = $unit->getAccountByName('現金')->subAccounts()->firstOrFail();

        Livewire::actingAs($user)
            ->test(Weekly::class)
            ->set('week_start_date', '2025-08-25')
            ->set('default_receipt_sub_account_id', $cashSub->id)
            ->set('days.2.entries.0.amount_8', 864)
            ->call('submit')
            ->assertHasNoErrors();

        $this->assertDatabaseCount('transactions', 1);
        $this->assertDatabaseHas('transactions', [
            'date' => '2025-08-27 00:00:00',
            'description' => '売上',
        ]);
    }
}
