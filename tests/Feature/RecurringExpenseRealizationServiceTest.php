<?php

namespace Tests\Feature;

use App\Models\BusinessUnit;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\SubAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Services\RecurringExpenseRealizationService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class RecurringExpenseRealizationServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 同月内の支払日は単一_transactionとして実現できる(): void
    {
        [$user, $plannedTransaction, $debit, $bank] = $this->createMonthlyExpensePlannedTransactionFixture();

        $realized = app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction,
            [
                'amount' => 10000,
                'payment_date' => '2025-01-25',
                'payment_sub_account_id' => $bank->id,
            ],
            $user,
        );

        $this->assertCount(1, $realized);

        $transaction = $realized->firstOrFail()->fresh('journalEntries');

        $this->assertFalse($transaction->is_planned);
        $this->assertSame('2025-01-25', $transaction->date->toDateString());
        $this->assertNull($transaction->settled_transaction_id);
        $this->assertCount(2, $transaction->journalEntries);

        $debitEntry = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $creditEntry = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($debit->id, $debitEntry?->sub_account_id);
        $this->assertSame(10000, $debitEntry?->net_amount);
        $this->assertSame($bank->id, $creditEntry?->sub_account_id);
        $this->assertSame(10000, $creditEntry?->net_amount);
    }

    #[Test]
    public function 前月の支払日は前払金経由の2本_transactionに分解される(): void
    {
        [$user, , $debit, $bank, $unit, $plannedTransactions] = $this->createMonthlyExpensePlannedTransactionFixture(
            planDayOfMonth: 25,
        );

        $februaryPlanned = $plannedTransactions->first(fn (Transaction $tx) => $tx->date?->month === 2);

        $realized = app(RecurringExpenseRealizationService::class)->realize(
            $februaryPlanned,
            [
                'amount' => 10000,
                'payment_date' => '2025-01-20',
                'payment_sub_account_id' => $bank->id,
            ],
            $user,
        );

        $this->assertCount(2, $realized);

        $prepaidExpense = $unit->getSubAccountByName('前払金', '前払金');

        /** @var Transaction $expenseTransaction */
        $expenseTransaction = $realized->first()->fresh('journalEntries');
        /** @var Transaction $paymentTransaction */
        $paymentTransaction = $realized->last()->fresh('journalEntries');

        $this->assertFalse($expenseTransaction->is_planned);
        $this->assertSame('2025-02-25', $expenseTransaction->date->toDateString());

        $expenseDebit = $expenseTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $expenseCredit = $expenseTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($debit->id, $expenseDebit?->sub_account_id);
        $this->assertSame(10000, $expenseDebit?->net_amount);
        $this->assertSame($prepaidExpense->id, $expenseCredit?->sub_account_id);
        $this->assertSame(10000, $expenseCredit?->net_amount);

        $this->assertSame('2025-01-20', $paymentTransaction->date->toDateString());
        $this->assertSame($expenseTransaction->id, $paymentTransaction->settled_transaction_id);
        $this->assertNull($paymentTransaction->recurring_transaction_plan_id);

        $paymentDebit = $paymentTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $paymentCredit = $paymentTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($prepaidExpense->id, $paymentDebit?->sub_account_id);
        $this->assertSame(10000, $paymentDebit?->net_amount);
        $this->assertSame($bank->id, $paymentCredit?->sub_account_id);
        $this->assertSame(10000, $paymentCredit?->net_amount);
    }

    #[Test]
    public function 翌月の支払日は未払金経由の2本_transactionに分解される(): void
    {
        [$user, $plannedTransaction, $debit, $bank, $unit] = $this->createMonthlyExpensePlannedTransactionFixture();

        $realized = app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction,
            [
                'amount' => 10000,
                'payment_date' => '2025-02-03',
                'payment_sub_account_id' => $bank->id,
            ],
            $user,
        );

        $this->assertCount(2, $realized);

        $accountsPayable = $unit->getSubAccountByName('未払金', '未払金');

        /** @var Transaction $expenseTransaction */
        $expenseTransaction = $realized->first()->fresh('journalEntries');
        /** @var Transaction $settlementTransaction */
        $settlementTransaction = $realized->last()->fresh('journalEntries');

        $this->assertFalse($expenseTransaction->is_planned);
        $this->assertSame('2025-01-25', $expenseTransaction->date->toDateString());

        $expenseDebit = $expenseTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $expenseCredit = $expenseTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($debit->id, $expenseDebit?->sub_account_id);
        $this->assertSame(10000, $expenseDebit?->net_amount);
        $this->assertSame($accountsPayable->id, $expenseCredit?->sub_account_id);
        $this->assertSame(10000, $expenseCredit?->net_amount);

        $this->assertSame('2025-02-03', $settlementTransaction->date->toDateString());
        $this->assertSame($expenseTransaction->id, $settlementTransaction->settled_transaction_id);
        $this->assertNull($settlementTransaction->recurring_transaction_plan_id);

        $settlementDebit = $settlementTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $settlementCredit = $settlementTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($accountsPayable->id, $settlementDebit?->sub_account_id);
        $this->assertSame(10000, $settlementDebit?->net_amount);
        $this->assertSame($bank->id, $settlementCredit?->sub_account_id);
        $this->assertSame(10000, $settlementCredit?->net_amount);
    }

    #[Test]
    public function 未来の支払日を指定すると精算_transactionは予定取引として作成される(): void
    {
        [$user, $plannedTransaction, , $bank] = $this->createMonthlyExpensePlannedTransactionFixture();

        $this->travelTo(now()->setDate(2025, 1, 20));

        try {
            $realized = app(RecurringExpenseRealizationService::class)->realize(
                $plannedTransaction,
                [
                    'amount' => 10000,
                    'payment_date' => '2025-02-15',
                    'payment_sub_account_id' => $bank->id,
                ],
                $user,
            );

            $settlementTransaction = $realized->last()->fresh();

            $this->assertTrue($settlementTransaction->is_planned);
        } finally {
            $this->travelBack();
        }
    }

    #[Test]
    public function 事業割合を実現時に上書きできる(): void
    {
        [$user, $plannedTransaction, , $bank] = $this->createMonthlyExpensePlannedTransactionFixture(
            businessRatio: 60,
        );

        $realized = app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction,
            [
                'amount' => 10000,
                'payment_date' => '2025-01-25',
                'payment_sub_account_id' => $bank->id,
                'business_ratio' => 80,
            ],
            $user,
        );

        $transaction = $realized->firstOrFail()->fresh('journalEntries');

        $businessDebit = $transaction->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->firstWhere('business_ratio', 80);

        $this->assertNotNull($businessDebit);
        $this->assertSame(8000, $businessDebit->net_amount);
    }

    #[Test]
    public function 翌月支払でも事業割合の上書きが費用計上側に反映される(): void
    {
        [$user, $plannedTransaction, $debit, $bank] = $this->createMonthlyExpensePlannedTransactionFixture(
            businessRatio: 60,
        );

        $realized = app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction,
            [
                'amount' => 10000,
                'payment_date' => '2025-02-03',
                'payment_sub_account_id' => $bank->id,
                'business_ratio' => 50,
            ],
            $user,
        );

        $expenseTransaction = $realized->first()->fresh('journalEntries');

        $businessDebit = $expenseTransaction->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->firstWhere('business_ratio', 50);

        $this->assertNotNull($businessDebit);
        $this->assertSame(5000, $businessDebit->net_amount);
    }

    #[Test]
    public function 年払いプランは支払月がズレても単一_transactionとして実現される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '年払い固定費テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $debit = $unit->getSubAccountByName('通信費', '通信費');
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $plan = $unit->createRecurringTransactionPlan([
            'name' => '年払いサブスク',
            'interval' => 'yearly',
            'month_of_year' => 3,
            'day_of_month' => 15,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $debit->id,
            'credit_sub_account_id' => $bank->id,
            'amount' => 60000,
        ], $user);

        $plannedTransaction = $unit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user)->firstOrFail();

        $realized = app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction,
            [
                'amount' => 60000,
                'payment_date' => '2025-04-01',
                'payment_sub_account_id' => $bank->id,
            ],
            $user,
        );

        $this->assertCount(1, $realized);

        $transaction = $realized->firstOrFail()->fresh('journalEntries');
        $this->assertSame('2025-04-01', $transaction->date->toDateString());
        $this->assertNull($transaction->settled_transaction_id);
    }

    #[Test]
    public function 収入プランの予定取引には使えない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '収入プラン拒否テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $sales = $unit->getSubAccountByName('売上高', '売上高');

        $plan = $unit->createRecurringTransactionPlan([
            'name' => '月次委託収入',
            'interval' => 'monthly',
            'day_of_month' => 25,
            'type' => RecurringTransactionPlan::TYPE_INCOME,
            'debit_sub_account_id' => $bank->id,
            'credit_sub_account_id' => $sales->id,
            'amount' => 10000,
        ], $user);

        $plannedTransaction = $unit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user)->firstOrFail();

        $this->expectException(ValidationException::class);

        app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction,
            [
                'amount' => 10000,
                'payment_date' => '2025-01-25',
                'payment_sub_account_id' => $bank->id,
            ],
            $user,
        );
    }

    #[Test]
    public function スキップされた予定取引には使えない(): void
    {
        [$user, $plannedTransaction, , $bank] = $this->createMonthlyExpensePlannedTransactionFixture();

        $plannedTransaction->forceFill(['is_skipped' => true])->save();

        $this->expectException(ValidationException::class);

        app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction->refresh(),
            [
                'amount' => 10000,
                'payment_date' => '2025-01-25',
                'payment_sub_account_id' => $bank->id,
            ],
            $user,
        );
    }

    #[Test]
    public function 既に本登録済みの取引には使えない(): void
    {
        [$user, $plannedTransaction, , $bank] = $this->createMonthlyExpensePlannedTransactionFixture();

        $plannedTransaction->forceFill(['is_planned' => false])->save();

        $this->expectException(ValidationException::class);

        app(RecurringExpenseRealizationService::class)->realize(
            $plannedTransaction->refresh(),
            [
                'amount' => 10000,
                'payment_date' => '2025-01-25',
                'payment_sub_account_id' => $bank->id,
            ],
            $user,
        );
    }

    /**
     * @return array{User, Transaction, SubAccount, SubAccount, BusinessUnit, Collection<int, Transaction>}
     */
    private function createMonthlyExpensePlannedTransactionFixture(
        int $planDayOfMonth = 25,
        ?int $businessRatio = null,
    ): array {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '月次固定費テスト']);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $debit = $unit->getSubAccountByName('通信費', '通信費');
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $attributes = [
            'name' => '月次通信費',
            'interval' => 'monthly',
            'day_of_month' => $planDayOfMonth,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $debit->id,
            'credit_sub_account_id' => $bank->id,
            'amount' => 10000,
        ];

        if ($businessRatio !== null) {
            $attributes['business_ratio'] = $businessRatio;
        }

        $plan = $unit->createRecurringTransactionPlan($attributes, $user);

        $plannedTransactions = $unit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);

        $plannedTransaction = $plannedTransactions
            ->first(fn (Transaction $tx) => $tx->date?->month === 1);

        if ($plannedTransaction === null) {
            $plannedTransaction = $plannedTransactions->firstOrFail();
        }

        return [$user, $plannedTransaction, $debit, $bank, $unit, $plannedTransactions];
    }
}
