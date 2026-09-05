<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\Transaction;
use App\Models\User;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CounterpartyTransactionTendencyTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function transaction_tendencyは取引が無ければunusedを返す(): void
    {
        [$unit] = $this->setupUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $this->assertSame(Counterparty::TRANSACTION_TENDENCY_UNUSED, $counterparty->transaction_tendency);
    }

    #[Test]
    public function transaction_tendencyは支払のみならmainly_payoutを返す(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_EXPENSE);
        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_PURCHASE);

        $this->assertSame(Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT, $counterparty->fresh()->transaction_tendency);
    }

    #[Test]
    public function transaction_tendencyは売上のみならmainly_revenueを返す(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_REVENUE);
        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_REVENUE);

        $this->assertSame(Counterparty::TRANSACTION_TENDENCY_MAINLY_REVENUE, $counterparty->fresh()->transaction_tendency);
    }

    #[Test]
    public function transaction_tendencyは件数拮抗ならmixedを返す(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_REVENUE);
        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_EXPENSE);

        $this->assertSame(Counterparty::TRANSACTION_TENDENCY_MIXED, $counterparty->fresh()->transaction_tendency);
    }

    #[Test]
    public function transaction_tendencyはeager_load済みのtransactionsを再クエリせずに使う(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_EXPENSE);
        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_PURCHASE);
        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_REVENUE);

        $loaded = Counterparty::query()
            ->with('transactions.journalEntries.subAccount.account')
            ->findOrFail($counterparty->id);

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $role = $loaded->transaction_tendency;

        $this->assertSame(Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT, $role);
        $this->assertSame(0, $queryCount, 'eager load 済みなら追加クエリは発生しないはず');
    }

    #[Test]
    public function transaction_tendencyはtransactionsだけロード済みでも_n_1にならない(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);
        // 複数件用意して、件数に比例したクエリが発生していないことを確認する。
        for ($i = 0; $i < 5; $i++) {
            $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_EXPENSE);
        }

        // transactions だけ eager load、深部の journal_entries チェーンは未ロード状態を作る。
        $loaded = Counterparty::query()
            ->with('transactions')
            ->findOrFail($counterparty->id);
        $this->assertFalse($loaded->transactions->first()->relationLoaded('journalEntries'));

        $queryCount = 0;
        DB::listen(function () use (&$queryCount): void {
            $queryCount++;
        });

        $role = $loaded->transaction_tendency;

        $this->assertSame(Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT, $role);
        // loadMissing で journalEntries / subAccount / account の3階層分のクエリで補填される。
        // 取引件数(5)に比例しないことを確認する（≤3 で十分に N+1 でないと言える）。
        $this->assertLessThanOrEqual(3, $queryCount, 'transactions 件数に比例したクエリは発生しないはず');
    }

    #[Test]
    public function transaction_tendencyは無効化されたtransactionを除外する(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();
        $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

        // 無効化された expense があっても、活きている revenue のみで判定される。
        $inactive = $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_EXPENSE);
        $inactive->update(['is_active' => false]);
        $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_REVENUE);

        $this->assertSame(Counterparty::TRANSACTION_TENDENCY_MAINLY_REVENUE, $counterparty->fresh()->transaction_tendency);
    }

    #[Test]
    public function transaction_tendencyは未来日のtransactionを除外する(): void
    {
        Carbon::setTestNow(Carbon::parse('2025-06-24 09:00:00'));

        try {
            [$unit, $fiscalYear, $user] = $this->setupUnit();
            $counterparty = Counterparty::factory()->create(['business_unit_id' => $unit->id]);

            // 過去日の expense 1件 + 未来日の revenue 2件 → 未来分は無視されて mainly_payout
            $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_EXPENSE, '2025-06-23');
            $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_REVENUE, '2025-12-31');
            $this->createTransaction($unit, $fiscalYear, $counterparty, $user, Transaction::KIND_REVENUE, '2025-07-01');

            $this->assertSame(Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT, $counterparty->fresh()->transaction_tendency);
        } finally {
            Carbon::setTestNow();
        }
    }

    #[Test]
    public function grouped_by_transaction_tendency_forは4キーすべてを含み該当なしは空になる(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();

        $payout = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'A_支払']);
        $this->createTransaction($unit, $fiscalYear, $payout, $user, Transaction::KIND_EXPENSE);

        $unused = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'B_未使用']);

        $grouped = Counterparty::groupedByTransactionTendencyFor($unit);

        $this->assertSame(Counterparty::TRANSACTION_TENDENCIES, $grouped->keys()->all());
        $this->assertTrue($grouped[Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT]->contains(fn (Counterparty $c) => $c->is($payout)));
        $this->assertTrue($grouped[Counterparty::TRANSACTION_TENDENCY_UNUSED]->contains(fn (Counterparty $c) => $c->is($unused)));
        $this->assertCount(0, $grouped[Counterparty::TRANSACTION_TENDENCY_MAINLY_REVENUE]);
        $this->assertCount(0, $grouped[Counterparty::TRANSACTION_TENDENCY_MIXED]);
    }

    #[Test]
    public function grouped_by_transaction_tendency_forは他_b_uの取引相手を含まない(): void
    {
        [$unit] = $this->setupUnit();
        [$otherUnit] = $this->setupUnit();

        Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => '自BU相手']);
        $otherCounterparty = Counterparty::factory()->create(['business_unit_id' => $otherUnit->id, 'name' => '他BU相手']);

        $grouped = Counterparty::groupedByTransactionTendencyFor($unit);

        $flat = $grouped->flatten(1);
        $this->assertFalse($flat->contains(fn (Counterparty $c) => $c->is($otherCounterparty)));
        $this->assertCount(1, $flat);
    }

    #[Test]
    public function grouped_by_transaction_tendency_forはname順に並ぶ(): void
    {
        [$unit, $fiscalYear, $user] = $this->setupUnit();

        $second = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'BBB']);
        $first = Counterparty::factory()->create(['business_unit_id' => $unit->id, 'name' => 'AAA']);
        $this->createTransaction($unit, $fiscalYear, $second, $user, Transaction::KIND_EXPENSE);
        $this->createTransaction($unit, $fiscalYear, $first, $user, Transaction::KIND_EXPENSE);

        $payouts = Counterparty::groupedByTransactionTendencyFor($unit)[Counterparty::TRANSACTION_TENDENCY_MAINLY_PAYOUT];

        $this->assertSame(['AAA', 'BBB'], $payouts->pluck('name')->all());
    }

    /**
     * @return array{0: BusinessUnit, 1: FiscalYear, 2: User}
     */
    private function setupUnit(): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'TransactionTendencyテスト事業体_'.uniqid()]);
        $fiscalYear = $unit->createFiscalYear(2025, $user)->refresh();

        return [$unit, $fiscalYear, $user];
    }

    private function createTransaction(BusinessUnit $unit, FiscalYear $fiscalYear, Counterparty $counterparty, User $user, string $kind, string $date = '2025-06-24'): Transaction
    {
        $transaction = Transaction::create([
            'fiscal_year_id' => $fiscalYear->id,
            'counterparty_id' => $counterparty->id,
            'date' => $date,
            'description' => 'transaction_tendency テスト取引',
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
            Transaction::KIND_PURCHASE => [
                ['仕入金額', '仕入金額', JournalEntry::TYPE_DEBIT, 3000],
                ['現金', '現金', JournalEntry::TYPE_CREDIT, 3000],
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
