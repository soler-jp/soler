<?php

namespace Tests\Feature;

use App\Auditing\AuditEvent;
use App\Auditing\AuditTargetRole;
use App\Models\AuditLog;
use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use App\Models\CreditCard;
use App\Models\CreditCardImportBatch;
use App\Models\CreditCardStatement;
use App\Models\CreditCardStatementLine;
use App\Models\JournalEntry;
use App\Models\RecurringTransactionPlan;
use App\Models\SubAccount;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\Group;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class CreditCardStatementLineRegistrarTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 未レビューの明細から取引を登録できる(): void
    {
        [$user, $line, $expenseSubAccount, $creditSubAccount] = $this->createRegisterableLine();

        $transaction = $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'description' => 'Amazonで文房具購入',
        ], $user);

        $this->assertSame(CreditCardStatementLine::STATUS_REGISTERED, $line->fresh()->status);
        $this->assertSame($transaction->id, $line->fresh()->transaction_id);
        $this->assertSame($user->id, $line->fresh()->reviewed_by);
        $this->assertSame('Amazonで文房具購入', $transaction->description);
        $this->assertSame($line->credit_card_import_batch_id, $transaction->credit_card_import_batch_id);
        $this->assertSame($user->id, $transaction->created_by);

        $debitEntry = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $creditEntry = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($expenseSubAccount->id, $debitEntry->sub_account_id);
        $this->assertSame($creditSubAccount->id, $creditEntry->sub_account_id);
        $this->assertStringContainsString('カード明細:', $transaction->remarks ?? '');
    }

    #[Test]
    public function used_onがない明細は登録できない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'used_on' => null,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('利用日が設定された明細行だけを登録できます。');

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);
    }

    #[Test]
    public function 決算済み年度の明細は登録できない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'used_on' => '2025-06-10',
        ]);

        $line->statement->creditCard->businessUnit->fiscalYears()
            ->where('year', 2025)
            ->update(['is_closed' => true]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('決算済みの会計年度に属する明細行は登録できません。');

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);
    }

    #[Test]
    public function 個人カードではowner_draw_sub_account_idを貸方に使う(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([], CreditCard::OWNERSHIP_TYPE_PERSONAL);

        $creditCard = $line->statement->creditCard;
        $businessUnit = $creditCard->businessUnit;
        $liabilitySubAccount = $businessUnit->getAccountByName('未払金')->subAccounts()->firstOrFail();
        $ownerDrawSubAccount = $businessUnit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $creditCard->forceFill([
            'liability_sub_account_id' => $liabilitySubAccount->id,
            'owner_draw_sub_account_id' => $ownerDrawSubAccount->id,
        ])->save();

        $transaction = $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);

        $creditEntry = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($ownerDrawSubAccount->id, $creditEntry->sub_account_id);
        $this->assertNotSame($liabilitySubAccount->id, $creditEntry->sub_account_id);
    }

    #[Test]
    public function 事業用カードではliability_sub_account_idを貸方に使う(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine();

        $creditCard = $line->statement->creditCard;
        $businessUnit = $creditCard->businessUnit;
        $liabilitySubAccount = $businessUnit->getAccountByName('未払金')->subAccounts()->firstOrFail();
        $ownerDrawSubAccount = $businessUnit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $creditCard->forceFill([
            'liability_sub_account_id' => $liabilitySubAccount->id,
            'owner_draw_sub_account_id' => $ownerDrawSubAccount->id,
        ])->save();

        $transaction = $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);

        $creditEntry = $transaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($liabilitySubAccount->id, $creditEntry->sub_account_id);
        $this->assertNotSame($ownerDrawSubAccount->id, $creditEntry->sub_account_id);
    }

    #[Test]
    public function 事業割合が100未満なら家事按分行が追加される(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'amount' => 11_000,
        ]);

        $transaction = $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'business_ratio' => 60,
        ], $user);

        $businessEntry = $transaction->journalEntries->firstWhere('business_ratio', 60);
        $householdEntry = $transaction->journalEntries
            ->where('type', JournalEntry::TYPE_DEBIT)
            ->firstWhere('business_ratio', null);

        $this->assertNotNull($businessEntry);
        $this->assertNotNull($householdEntry);
        $this->assertSame(6_000, $businessEntry->net_amount);
        $this->assertSame(600, $businessEntry->tax_amount);
        $this->assertSame(4_400, $householdEntry->net_amount);
    }

    #[Test]
    public function 非費用科目に事業割合を指定すると登録できない(): void
    {
        [$user, $line] = $this->createRegisterableLine();
        $assetSubAccount = $line->statement->creditCard->businessUnit
            ->getAccountByName('現金')
            ->subAccounts()
            ->firstOrFail();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('事業割合は借方の費用科目でのみ指定できます。');

        $line->registerTransaction([
            'debit_sub_account_id' => $assetSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'business_ratio' => 60,
        ], $user);
    }

    #[Test]
    public function 取込バッチのない明細は登録できない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'credit_card_import_batch_id' => null,
        ], mutateBatch: false);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('取込バッチに紐づかない明細行は登録できません。');

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);
    }

    #[Test]
    public function 金額ゼロの明細は登録できない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'amount' => 0,
        ]);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('0円以下の明細行は登録できません。');

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);
    }

    #[Test]
    public function 登録取消で明細を未レビューに戻し取引を無効化できる(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine();

        $transaction = $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);

        $line->cancelTransactionRegistration($user, '誤登録のためやり直し');

        $this->assertSame(CreditCardStatementLine::STATUS_UNREVIEWED, $line->fresh()->status);
        $this->assertNull($line->fresh()->transaction_id);
        $this->assertSame('誤登録のためやり直し', $line->fresh()->memo);
        $this->assertFalse($transaction->fresh()->is_active);
        $this->assertSame('誤登録のためやり直し', $transaction->fresh()->deactivation_reason);
    }

    #[Test]
    #[Group('mysql')]
    public function 登録済み明細は二重登録できない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine();

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('未レビューの明細行だけを登録できます。');

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);
    }

    #[Test]
    public function 明細登録時にtransaction_created監査ログを記録する(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine();

        $transaction = $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'description' => '監査ログ確認',
        ], $user);

        $this->assertSame(
            1,
            AuditLog::query()->where('event_type', AuditEvent::TransactionCreated->value)->count(),
        );

        $auditLog = AuditLog::query()
            ->with('targets')
            ->where('event_type', AuditEvent::TransactionCreated->value)
            ->latest('id')
            ->firstOrFail();

        $this->assertSame($user->id, $auditLog->actor_id);
        $this->assertSame(
            $line->statement->creditCard->business_unit_id,
            $auditLog->business_unit_id,
        );

        $subject = $auditLog->targets->firstWhere('role', AuditTargetRole::Subject);
        $this->assertNotNull($subject);
        $this->assertSame($transaction->getMorphClass(), $subject?->auditable_type);
        $this->assertSame((string) $transaction->getKey(), $subject?->auditable_id);
    }

    #[Test]
    public function 未所属ユーザーは明細を登録できない(): void
    {
        [$owner, $line, $expenseSubAccount] = $this->createRegisterableLine();
        $otherUser = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $otherUser);
    }

    #[Test]
    public function 未所属ユーザーは明細の登録取消ができない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine();

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);

        $otherUser = User::factory()->create();

        $this->expectException(AuthorizationException::class);

        $line->cancelTransactionRegistration($otherUser);
    }

    #[Test]
    public function 予定取引として登録すると指定月分を確定しつつ明細に紐付ける(): void
    {
        [$user, $line, $expenseSubAccount, $creditSubAccount] = $this->createRegisterableLine([
            'used_on' => '2025-03-11',
            'amount' => 4_400,
        ]);

        $businessUnit = $line->statement->creditCard->businessUnit;
        $fiscalYear = $businessUnit->fiscalYears()->where('year', 2025)->firstOrFail();
        $originalCreditSubAccount = $this->planCreditSubAccountFor($businessUnit);

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => 'サブスクA',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $originalCreditSubAccount->id,
            'amount' => 5_000,
            'tax_amount' => 0,
        ], $user);

        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);

        $februaryPlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 2);
        $marchPlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 3);

        $this->assertNotNull($februaryPlanned);
        $this->assertNotNull($marchPlanned);

        $confirmed = $line->registerTransactionAsRecurring($februaryPlanned, [
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);

        $line->refresh();

        $this->assertSame($februaryPlanned->id, $confirmed->id);
        $this->assertSame(CreditCardStatementLine::STATUS_REGISTERED, $line->status);
        $this->assertSame($confirmed->id, $line->transaction_id);
        $this->assertFalse($confirmed->is_planned);
        $this->assertSame('2025-03-11', $confirmed->date->toDateString());
        $this->assertSame($plan->id, $confirmed->recurring_transaction_plan_id);

        $debitEntry = $confirmed->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $creditEntry = $confirmed->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($expenseSubAccount->id, $debitEntry?->sub_account_id);
        $this->assertSame($creditSubAccount->id, $creditEntry?->sub_account_id);
        $this->assertSame(4_400, (int) $creditEntry?->net_amount + (int) $creditEntry?->tax_amount);

        $this->assertTrue(
            $plan->transactions()
                ->where('is_planned', true)
                ->where('is_active', true)
                ->where('id', $marchPlanned->id)
                ->exists(),
            '3月分は未確定のまま残っている',
        );
    }

    #[Test]
    public function スキップ済みの予定取引は紐付け対象にできない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'used_on' => '2025-03-11',
            'amount' => 4_400,
        ]);

        $businessUnit = $line->statement->creditCard->businessUnit;
        $fiscalYear = $businessUnit->fiscalYears()->where('year', 2025)->firstOrFail();
        $originalCreditSubAccount = $this->planCreditSubAccountFor($businessUnit);

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => 'サブスクA',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $originalCreditSubAccount->id,
            'amount' => 5_000,
            'tax_amount' => 0,
        ], $user);

        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);
        $marchPlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 3);

        $plan->skipPlannedTransaction($marchPlanned->id, $user);
        $marchPlanned->refresh();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('選択した予定取引はスキップされています。');

        $line->registerTransactionAsRecurring($marchPlanned, [
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);
    }

    #[Test]
    public function 収入計画の予定取引は紐付け対象にできない(): void
    {
        [$user, $line] = $this->createRegisterableLine();
        $businessUnit = $line->statement->creditCard->businessUnit;

        $depositSubAccount = $businessUnit->getSubAccountByName('その他の預金', 'その他の預金');
        $salesSubAccount = $businessUnit->getSubAccountByName('売上高', '売上高');

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => '定期収入',
            'interval' => 'monthly',
            'day_of_month' => 15,
            'type' => RecurringTransactionPlan::TYPE_INCOME,
            'debit_sub_account_id' => $depositSubAccount->id,
            'credit_sub_account_id' => $salesSubAccount->id,
            'amount' => 10_000,
        ], $user);

        $fiscalYear = $businessUnit->fiscalYears()->where('year', 2025)->firstOrFail();
        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);
        $plannedTransaction = $plannedTransactions->first();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('支出の定期取引だけをクレジット明細に紐付けできます。');

        $line->registerTransactionAsRecurring($plannedTransaction, [], $user);
    }

    #[Test]
    public function 他事業体の予定取引は紐付けできない(): void
    {
        [$user, $line] = $this->createRegisterableLine();
        $otherUser = User::factory()->create();
        $otherUnit = $otherUser->createBusinessUnitWithDefaults(['name' => '別事業']);
        $otherFiscalYear = $otherUnit->createFiscalYear(2025, $otherUser);
        $otherExpense = $otherUnit->getAccountByName('消耗品費')->subAccounts()->firstOrFail();
        $otherCredit = $this->planCreditSubAccountFor($otherUnit);

        $otherPlan = $otherUnit->createRecurringTransactionPlan([
            'name' => '別事業のサブスク',
            'interval' => 'monthly',
            'day_of_month' => 10,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $otherExpense->id,
            'credit_sub_account_id' => $otherCredit->id,
            'amount' => 3_000,
        ], $otherUser);

        $plannedTransactions = $otherUnit->generatePlannedTransactionsForPlan($otherPlan, $otherFiscalYear, $otherUser);
        $plannedTransaction = $plannedTransactions->first();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('選択中の事業体に属する定期取引を指定してください。');

        $line->registerTransactionAsRecurring($plannedTransaction, [], $user);
    }

    #[Test]
    public function 会計年度が異なる予定取引は紐付けできない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'used_on' => '2025-06-15',
        ]);

        $businessUnit = $line->statement->creditCard->businessUnit;
        $originalCreditSubAccount = $this->planCreditSubAccountFor($businessUnit);
        $fy2026 = $businessUnit->fiscalYears()->where('year', 2026)->firstOrFail();

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => 'サブスクB',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $originalCreditSubAccount->id,
            'amount' => 5_000,
        ], $user);

        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fy2026, $user);
        $otherYearPlanned = $plannedTransactions->first();

        $this->expectException(ValidationException::class);
        $this->expectExceptionMessage('選択した予定取引は、この明細の会計年度に属していません。');

        $line->registerTransactionAsRecurring($otherYearPlanned, [], $user);
    }

    #[Test]
    public function personal_cardで前月に立替えた予定取引は前払金経由で分解される(): void
    {
        [$user, $line, $expenseSubAccount, $ownerDrawSubAccount] = $this->createRegisterableLine(
            [
                'used_on' => '2025-02-05',
                'amount' => 10_000,
            ],
            ownershipType: CreditCard::OWNERSHIP_TYPE_PERSONAL,
        );

        $businessUnit = $line->statement->creditCard->businessUnit;
        $fiscalYear = $businessUnit->fiscalYears()->where('year', 2025)->firstOrFail();
        $originalCredit = $this->planCreditSubAccountFor($businessUnit);

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => 'docomo通信費',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $originalCredit->id,
            'amount' => 10_000,
        ], $user);

        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);
        $marchPlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 3);

        $confirmed = $line->registerTransactionAsRecurring($marchPlanned, [], $user);

        $line->refresh();

        // The line is linked to the payment tx (2/5)
        $this->assertSame($confirmed->id, $line->transaction_id);
        $this->assertSame('2025-02-05', $confirmed->date->toDateString());
        $this->assertNotSame($marchPlanned->id, $confirmed->id);

        $prepaid = $businessUnit->getSubAccountByName('前払金', '前払金');

        $paymentDebit = $confirmed->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $paymentCredit = $confirmed->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($prepaid->id, $paymentDebit?->sub_account_id);
        $this->assertSame(10_000, $paymentDebit?->net_amount);
        $this->assertSame($ownerDrawSubAccount->id, $paymentCredit?->sub_account_id);

        // The plan-owned tx is the expense recognition on the planned date
        $expenseTransaction = $marchPlanned->fresh('journalEntries');

        $this->assertFalse($expenseTransaction->is_planned);
        $this->assertSame('2025-03-20', $expenseTransaction->date->toDateString());

        $expenseDebit = $expenseTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $expenseCredit = $expenseTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($expenseSubAccount->id, $expenseDebit?->sub_account_id);
        $this->assertSame(10_000, $expenseDebit?->net_amount);
        $this->assertSame($prepaid->id, $expenseCredit?->sub_account_id);

        $this->assertSame($expenseTransaction->id, $confirmed->settled_transaction_id);
    }

    #[Test]
    public function personal_cardで翌月に立替えた予定取引は未払金経由で分解される(): void
    {
        [$user, $line, $expenseSubAccount, $ownerDrawSubAccount] = $this->createRegisterableLine(
            [
                'used_on' => '2025-02-05',
                'amount' => 10_000,
            ],
            ownershipType: CreditCard::OWNERSHIP_TYPE_PERSONAL,
        );

        $businessUnit = $line->statement->creditCard->businessUnit;
        $fiscalYear = $businessUnit->fiscalYears()->where('year', 2025)->firstOrFail();
        $originalCredit = $this->planCreditSubAccountFor($businessUnit);

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => 'docomo通信費',
            'interval' => 'monthly',
            'day_of_month' => 25,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $originalCredit->id,
            'amount' => 10_000,
        ], $user);

        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);
        $januaryPlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 1);

        $confirmed = $line->registerTransactionAsRecurring($januaryPlanned, [], $user);

        $line->refresh();

        $this->assertSame($confirmed->id, $line->transaction_id);
        $this->assertSame('2025-02-05', $confirmed->date->toDateString());
        $this->assertNotSame($januaryPlanned->id, $confirmed->id);

        $accountsPayable = $businessUnit->getSubAccountByName('未払金', '未払金');

        $paymentDebit = $confirmed->journalEntries->firstWhere('type', JournalEntry::TYPE_DEBIT);
        $paymentCredit = $confirmed->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);

        $this->assertSame($accountsPayable->id, $paymentDebit?->sub_account_id);
        $this->assertSame($ownerDrawSubAccount->id, $paymentCredit?->sub_account_id);

        $expenseTransaction = $januaryPlanned->fresh('journalEntries');
        $this->assertSame('2025-01-25', $expenseTransaction->date->toDateString());

        $expenseCredit = $expenseTransaction->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame($accountsPayable->id, $expenseCredit?->sub_account_id);
    }

    #[Test]
    public function personal_cardで分解登録した明細を取消すと費用計上側の取引も無効化される(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine(
            [
                'used_on' => '2025-02-05',
                'amount' => 10_000,
            ],
            ownershipType: CreditCard::OWNERSHIP_TYPE_PERSONAL,
        );

        $businessUnit = $line->statement->creditCard->businessUnit;
        $fiscalYear = $businessUnit->fiscalYears()->where('year', 2025)->firstOrFail();
        $originalCredit = $this->planCreditSubAccountFor($businessUnit);

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => 'docomo通信費',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $originalCredit->id,
            'amount' => 10_000,
        ], $user);

        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);
        $marchPlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 3);

        $paymentTransaction = $line->registerTransactionAsRecurring($marchPlanned, [], $user);
        $expenseTransaction = $marchPlanned->fresh();

        $this->assertSame($expenseTransaction->id, $paymentTransaction->settled_transaction_id);

        $line->cancelTransactionRegistration($user, 'テスト取消');

        $this->assertSame(CreditCardStatementLine::STATUS_UNREVIEWED, $line->fresh()->status);
        $this->assertNull($line->fresh()->transaction_id);
        $this->assertFalse($paymentTransaction->fresh()->is_active);
        $this->assertFalse(
            $expenseTransaction->fresh()->is_active,
            '前払金経由の分解の費用計上側 tx も無効化されるべき',
        );
    }

    #[Test]
    public function personal_cardで同月内の立替えは単一_transactionのまま確定する(): void
    {
        [$user, $line, $expenseSubAccount, $ownerDrawSubAccount] = $this->createRegisterableLine(
            [
                'used_on' => '2025-03-25',
                'amount' => 10_000,
            ],
            ownershipType: CreditCard::OWNERSHIP_TYPE_PERSONAL,
        );

        $businessUnit = $line->statement->creditCard->businessUnit;
        $fiscalYear = $businessUnit->fiscalYears()->where('year', 2025)->firstOrFail();
        $originalCredit = $this->planCreditSubAccountFor($businessUnit);

        $plan = $businessUnit->createRecurringTransactionPlan([
            'name' => 'docomo通信費',
            'interval' => 'monthly',
            'day_of_month' => 20,
            'type' => RecurringTransactionPlan::TYPE_EXPENSE,
            'debit_sub_account_id' => $expenseSubAccount->id,
            'credit_sub_account_id' => $originalCredit->id,
            'amount' => 10_000,
        ], $user);

        $plannedTransactions = $businessUnit->generatePlannedTransactionsForPlan($plan, $fiscalYear, $user);
        $marchPlanned = $plannedTransactions->first(fn ($tx) => (int) $tx->date->month === 3);

        $confirmed = $line->registerTransactionAsRecurring($marchPlanned, [], $user);

        // In single case the plan-owned tx is directly returned/linked (same id).
        $this->assertSame($marchPlanned->id, $confirmed->id);
        $this->assertSame('2025-03-25', $confirmed->date->toDateString());
        $this->assertNull($confirmed->settled_transaction_id);

        $credit = $confirmed->journalEntries->firstWhere('type', JournalEntry::TYPE_CREDIT);
        $this->assertSame($ownerDrawSubAccount->id, $credit?->sub_account_id);
    }

    #[Test]
    public function 登録時に_counterparty_id_が付いていれば_alias_が学習される(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'merchant_name' => 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP',
        ]);
        $this->useRakutenParser($line);
        $businessUnit = $line->statement->creditCard->businessUnit;
        $counterparty = Counterparty::factory()->create([
            'business_unit_id' => $businessUnit->id,
            'name' => 'Amazon',
        ]);

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'counterparty_id' => $counterparty->id,
        ], $user);

        $alias = CounterpartyAlias::query()->firstWhere('counterparty_id', $counterparty->id);
        $this->assertNotNull($alias);
        $this->assertSame('rakuten_csv_v1', $alias->source);
        $this->assertSame('AMAZON.CO.JP', $alias->normalized_key);
        $this->assertSame($businessUnit->id, $alias->business_unit_id);
    }

    #[Test]
    public function 登録時に_counterparty_name_で新規_cp_を作った場合も_alias_が学習される(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'merchant_name' => 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP',
        ]);
        $this->useRakutenParser($line);

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            'counterparty_name' => 'Amazon (初回)',
        ], $user);

        $this->assertSame(1, CounterpartyAlias::query()->count());
        $alias = CounterpartyAlias::query()->first();
        $this->assertSame('AMAZON.CO.JP', $alias->normalized_key);
        $this->assertSame('Amazon (初回)', $alias->counterparty->name);
    }

    #[Test]
    public function 登録時に_counterparty_を指定しないと_alias_は学習されない(): void
    {
        [$user, $line, $expenseSubAccount] = $this->createRegisterableLine([
            'merchant_name' => 'ＶＩＳＡ国内利用　VS AMAZON.CO.JP',
        ]);
        $this->useRakutenParser($line);

        $line->registerTransaction([
            'debit_sub_account_id' => $expenseSubAccount->id,
            'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
        ], $user);

        $this->assertSame(0, CounterpartyAlias::query()->count());
    }

    /**
     * createRegisterableLine() のデフォルト batch は parser_key='generic_csv_v1' なので、
     * Rakuten の VISA プレフィックス剥がしを試したいテスト用にここで rakuten_csv_v1 に差し替える。
     */
    private function useRakutenParser(CreditCardStatementLine $line): void
    {
        $line->importBatch()->update(['parser_key' => 'rakuten_csv_v1']);
    }

    private function planCreditSubAccountFor($businessUnit): SubAccount
    {
        return $businessUnit->getSubAccountByName('その他の預金', 'その他の預金');
    }

    private function createRegisterableLine(
        array $lineOverrides = [],
        string $ownershipType = CreditCard::OWNERSHIP_TYPE_BUSINESS,
        bool $mutateBatch = true,
    ): array {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'カード登録テスト事業']);
        $unit->createFiscalYear(2025, $user);
        $unit->createFiscalYear(2026, $user);

        $cardSubAccount = $ownershipType === CreditCard::OWNERSHIP_TYPE_BUSINESS
            ? $unit->getAccountByName('未払金')->subAccounts()->firstOrFail()
            : $unit->getAccountByName('事業主借')->subAccounts()->firstOrFail();

        $creditCard = CreditCard::factory()->create([
            'business_unit_id' => $unit->id,
            'ownership_type' => $ownershipType,
            'liability_sub_account_id' => $ownershipType === CreditCard::OWNERSHIP_TYPE_BUSINESS ? $cardSubAccount->id : null,
            'owner_draw_sub_account_id' => $ownershipType === CreditCard::OWNERSHIP_TYPE_PERSONAL ? $cardSubAccount->id : null,
        ]);

        $statement = CreditCardStatement::factory()->create([
            'credit_card_id' => $creditCard->id,
            'statement_year' => 2025,
            'statement_month' => 6,
        ]);

        $batch = CreditCardImportBatch::factory()->create([
            'credit_card_statement_id' => $statement->id,
            'uploaded_by' => $user->id,
        ]);

        $line = CreditCardStatementLine::factory()->create(array_merge([
            'credit_card_statement_id' => $statement->id,
            'credit_card_import_batch_id' => $mutateBatch ? $batch->id : null,
            'used_on' => '2025-06-15',
            'merchant_name' => 'AMAZON',
            'description' => 'AMAZON MARKETPLACE',
            'amount' => 1_100,
            'status' => CreditCardStatementLine::STATUS_UNREVIEWED,
            'is_active' => true,
        ], $lineOverrides));

        $expenseSubAccount = $unit->getAccountByName('消耗品費')->subAccounts()->firstOrFail();

        return [$user, $line, $expenseSubAccount, $cardSubAccount];
    }
}
