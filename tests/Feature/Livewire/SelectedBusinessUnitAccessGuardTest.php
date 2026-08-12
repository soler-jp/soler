<?php

namespace Tests\Feature\Livewire;

use App\Livewire\Dashboard\MonthlyTransactionTable;
use App\Livewire\Pages\AccountSummaryIndex;
use App\Livewire\Pages\AccountTypeTransactionIndex;
use App\Livewire\Pages\TransactionJournalIndex;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

/**
 * membership を失ったユーザーが選択中 BusinessUnit を参照する Livewire コンポーネントを
 * 開いたとき、null 参照で 500 落ちせず AuthorizationException で明確に拒否されることを固定する。
 */
class SelectedBusinessUnitAccessGuardTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 所属を失うと_monthly_transaction_tableは認可例外を投げる(): void
    {
        $user = $this->createUserAndStripMembership();
        $this->actingAs($user);
        $this->withoutExceptionHandling();

        $this->expectException(AuthorizationException::class);
        Livewire::test(MonthlyTransactionTable::class, [
            'accountType' => 'revenue',
            'yearMonth' => '2025-01',
        ]);
    }

    #[Test]
    public function 所属を失うと_account_summary_indexは認可例外を投げる(): void
    {
        $user = $this->createUserAndStripMembership();
        $this->actingAs($user);
        $this->withoutExceptionHandling();

        $this->expectException(AuthorizationException::class);
        Livewire::test(AccountSummaryIndex::class);
    }

    #[Test]
    public function 所属を失うと_account_type_transaction_indexは認可例外を投げる(): void
    {
        $user = $this->createUserAndStripMembership();
        $this->actingAs($user);
        $this->withoutExceptionHandling();

        $this->expectException(AuthorizationException::class);
        Livewire::test(AccountTypeTransactionIndex::class, ['kind' => 'revenue']);
    }

    #[Test]
    public function 所属を失うと_transaction_journal_indexは認可例外を投げる(): void
    {
        $user = $this->createUserAndStripMembership();
        $this->actingAs($user);
        $this->withoutExceptionHandling();

        $this->expectException(AuthorizationException::class);
        Livewire::test(TransactionJournalIndex::class);
    }

    private function createUserAndStripMembership(): User
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'テスト事業体']);
        $unit->createFiscalYear(2025, $user);
        $unit->refresh();

        // membership を DB 直接削除して stale な current_business_unit_id だけ残す
        DB::table('business_unit_memberships')
            ->where('business_unit_id', $unit->id)
            ->where('user_id', $user->id)
            ->delete();

        return $user->refresh();
    }
}
