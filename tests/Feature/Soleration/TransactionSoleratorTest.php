<?php

namespace Tests\Feature\Soleration;

use App\Models\Account;
use App\Models\BusinessUnit;
use App\Models\FiscalYear;
use App\Models\JournalEntry;
use App\Models\SubAccount;
use App\Models\Transaction;
use App\Models\User;
use App\Services\Soleration\SolerationResult;
use App\Services\Soleration\TransactionSolerator;
use App\Services\TransactionRegistrar;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class TransactionSoleratorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 現金売上を日常語に翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $cash = $unit->getSubAccountByName('現金', '現金');

        $transaction = $this->registerSingleRevenue($fiscalYear, $user, $cash, gross: 5000);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertInstanceOf(SolerationResult::class, $result);
        $this->assertSame('5,000円の売上を現金で受け取りました。', $result->summary);
        $this->assertCount(1, $result->sources);
        $this->assertTrue($result->sources->first()->is($transaction));
    }

    #[Test]
    public function 銀行口座への売上を_sub_accountの表示名で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $transaction = $this->registerSingleRevenue($fiscalYear, $user, $bank, gross: 8000);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('8,000円の売上を%sで受け取りました。', $bank->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 事業主借での個人受取売上を_sub_accountの表示名で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $ownerLoan = $unit->getSubAccountByName('事業主借', '事業主借');

        $transaction = $this->registerSingleRevenue($fiscalYear, $user, $ownerLoan, gross: 3000);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        // 事業主借のデフォルト SubAccount は ui_label 「その他」を持つ。
        $this->assertSame(
            sprintf('3,000円の売上を%sで受け取りました。', $ownerLoan->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 掛売上は代金未受領の文で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $receivable = $unit->getSubAccountByName('売掛金', '売掛金');

        $transaction = $this->registerSingleRevenue($fiscalYear, $user, $receivable, gross: 10000);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            '10,000円の売上を計上しました。代金はまだ受け取っていません。',
            $result->summary,
        );
    }

    #[Test]
    public function 源泉徴収付き売上は差引後の入金額を含めて翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $withholding = $unit->getSubAccountByName('事業主貸', '源泉徴収');
        $revenue = $this->firstRevenueSubAccount($unit);

        $transaction = app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-30',
            'description' => '講師料入金 (源泉徴収控除後)',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $bank->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 44_895,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $withholding->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 5_105,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $revenue->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => 50_000,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
            ],
        ], $user);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf(
                '50,000円の売上のうち、源泉徴収で5,105円が差し引かれ、44,895円を%sで受け取りました。',
                $bank->displayName(),
            ),
            $result->summary,
        );
    }

    #[Test]
    public function 現金経費を支払済み経費として翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $expense = $unit->getSubAccountByName('消耗品費', '消耗品費');
        $cash = $unit->getSubAccountByName('現金', '現金');

        $transaction = $this->registerSingleExpense($fiscalYear, $user, $expense, $cash, gross: 300);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame('消耗品費として300円を現金で支払いました。', $result->summary);
    }

    #[Test]
    public function 口座支払経費を支払済み経費として翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $expense = $unit->getSubAccountByName('地代家賃', '地代家賃');
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $transaction = $this->registerSingleExpense($fiscalYear, $user, $expense, $bank, gross: 80000);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('地代家賃として80,000円を%sで支払いました。', $bank->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 個人立替経費を_sub_accountの表示名で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $expense = $unit->getSubAccountByName('消耗品費', '消耗品費');
        $ownerLoan = $unit->getSubAccountByName('事業主借', '事業主借');

        $transaction = $this->registerSingleExpense($fiscalYear, $user, $expense, $ownerLoan, gross: 500);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('消耗品費として500円を%sで支払いました。', $ownerLoan->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 未払金の経費は代金未払いの文で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $expense = $unit->getSubAccountByName('消耗品費', '消耗品費');
        $payable = $unit->getSubAccountByName('未払金', '未払金');

        $transaction = $this->registerSingleExpense($fiscalYear, $user, $expense, $payable, gross: 1200);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            '1,200円の消耗品費を計上しました。代金はまだ支払っていません。',
            $result->summary,
        );
    }

    #[Test]
    public function 買掛金の仕入は代金未払いの文で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $purchase = $unit->getSubAccountByName('仕入金額', '仕入金額');
        $payable = $unit->getSubAccountByName('買掛金', '買掛金');

        $transaction = $this->registerSingleExpense($fiscalYear, $user, $purchase, $payable, gross: 50000);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            '50,000円の仕入金額を計上しました。代金はまだ支払っていません。',
            $result->summary,
        );
    }

    #[Test]
    public function 売掛金の回収を回収文で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');
        $receivable = $unit->getSubAccountByName('売掛金', '売掛金');

        $transaction = $this->registerSettlement(
            $fiscalYear,
            $user,
            debitSubAccount: $bank,
            creditSubAccount: $receivable,
            gross: 10000,
        );

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('まだ受け取ってなかった10,000円を%sで受け取りました。', $bank->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 未払金の支払を未払文で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $payable = $unit->getSubAccountByName('未払金', '未払金');
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $transaction = $this->registerSettlement(
            $fiscalYear,
            $user,
            debitSubAccount: $payable,
            creditSubAccount: $bank,
            gross: 1200,
        );

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('まだ支払っていなかった1,200円を%sから支払いました。', $bank->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 買掛金の支払も未払文で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $payable = $unit->getSubAccountByName('買掛金', '買掛金');
        $cash = $unit->getSubAccountByName('現金', '現金');

        $transaction = $this->registerSettlement(
            $fiscalYear,
            $user,
            debitSubAccount: $payable,
            creditSubAccount: $cash,
            gross: 50000,
        );

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            'まだ支払っていなかった50,000円を現金から支払いました。',
            $result->summary,
        );
    }

    #[Test]
    public function 口座から現金への引き出しを資金移動で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $cash = $unit->getSubAccountByName('現金', '現金');
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $transaction = $this->registerSettlement(
            $fiscalYear,
            $user,
            debitSubAccount: $cash,
            creditSubAccount: $bank,
            gross: 30000,
        );

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('%sから現金へ30,000円を移動しました。', $bank->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 個人から事業への資金投入を資金移動で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $cash = $unit->getSubAccountByName('現金', '現金');
        $ownerLoan = $unit->getSubAccountByName('事業主借', '事業主借');

        $transaction = $this->registerSettlement(
            $fiscalYear,
            $user,
            debitSubAccount: $cash,
            creditSubAccount: $ownerLoan,
            gross: 20000,
        );

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('%sから現金へ20,000円を移動しました。', $ownerLoan->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 事業から個人への引き出しを資金移動で翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $ownerDraw = $unit->getSubAccountByName('事業主貸', '事業主貸');
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $transaction = $this->registerSettlement(
            $fiscalYear,
            $user,
            debitSubAccount: $ownerDraw,
            creditSubAccount: $bank,
            gross: 15000,
        );

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf('%sから%sへ15,000円を移動しました。', $bank->displayName(), $ownerDraw->displayName()),
            $result->summary,
        );
    }

    #[Test]
    public function 家事按分の複合仕訳を事業分と個人分に分けて翻訳する(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $expense = $unit->getSubAccountByName('消耗品費', '消耗品費');
        $ownerDraw = $unit->getSubAccountByName('事業主貸', '事業主貸');
        $bank = $unit->getSubAccountByName('その他の預金', 'その他の預金');

        $transaction = app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '家事按分の経費',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 4000,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $ownerDraw->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 6000,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $bank->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => 10000,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $user);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertSame(
            sprintf(
                '%sから10,000円を支払い、そのうち4,000円を消耗品費として経費にしました。',
                $bank->displayName(),
            ),
            $result->summary,
        );
    }

    #[Test]
    public function 対応外の仕訳は汎用フォールバックを返す(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();

        // 家事按分の debit が2件を超える複合仕訳は MVP スコープ外でフォールバックに落ちる。
        $expenseA = $unit->getSubAccountByName('消耗品費', '消耗品費');
        $expenseB = $unit->getSubAccountByName('通信費', '通信費');
        $ownerDraw = $unit->getSubAccountByName('事業主貸', '事業主貸');
        $cash = $unit->getSubAccountByName('現金', '現金');

        $transaction = app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '複数費目の家事按分',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $expenseA->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 200,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $expenseB->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 300,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $ownerDraw->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 500,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $cash->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => 1000,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $user);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertStringContainsString('2025-04-01', $result->summary);
        $this->assertStringContainsString('1,000円', $result->summary);
        $this->assertStringContainsString('詳細は仕訳をご確認ください', $result->summary);
    }

    #[Test]
    public function actorがnullなら_authorization_exception(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();
        $cash = $unit->getSubAccountByName('現金', '現金');

        $transaction = $this->registerSingleRevenue($fiscalYear, $user, $cash, gross: 5000);

        $this->expectException(AuthorizationException::class);
        app(TransactionSolerator::class)->solerate($transaction, null);
    }

    #[Test]
    public function 他_business_unitのactorでは_authorization_exception(): void
    {
        [$owner, $unit, $fiscalYear] = $this->createInitializedUser();
        [$other] = $this->createInitializedUser('他事業');
        $cash = $unit->getSubAccountByName('現金', '現金');

        $transaction = $this->registerSingleRevenue($fiscalYear, $owner, $cash, gross: 5000);

        $this->expectException(AuthorizationException::class);
        app(TransactionSolerator::class)->solerate($transaction, $other);
    }

    /**
     * @return array{0: User, 1: BusinessUnit, 2: FiscalYear}
     */
    private function createInitializedUser(string $name = 'Soleration テスト事業'): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => $name]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);
        $unit->refresh();

        return [$user, $unit, $fiscalYear];
    }

    /**
     * debit: 任意の SubAccount / credit: 先頭の売上 SubAccount のシンプルな売上仕訳を登録する。
     */
    private function registerSingleRevenue(
        FiscalYear $fiscalYear,
        User $user,
        SubAccount $debitSubAccount,
        int $gross,
    ): Transaction {
        $revenue = $this->firstRevenueSubAccount($fiscalYear->businessUnit);

        return app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '売上',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $debitSubAccount->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $gross,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $revenue->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $gross,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_SALES_10,
            ],
        ], $user);
    }

    /**
     * debit: 経費 or 仕入 の SubAccount / credit: 任意の SubAccount のシンプルな支払仕訳を登録する。
     */
    private function registerSingleExpense(
        FiscalYear $fiscalYear,
        User $user,
        SubAccount $debitSubAccount,
        SubAccount $creditSubAccount,
        int $gross,
    ): Transaction {
        return app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '経費',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $debitSubAccount->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $gross,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $creditSubAccount->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $gross,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $user);
    }

    /**
     * 収益・費用を含まない資金移動 / 債権債務決済のシンプルな仕訳を登録する。
     * 全 entry を OUT_OF_SCOPE で計上する。
     */
    private function registerSettlement(
        FiscalYear $fiscalYear,
        User $user,
        SubAccount $debitSubAccount,
        SubAccount $creditSubAccount,
        int $gross,
    ): Transaction {
        return app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '決済・資金移動',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $debitSubAccount->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => $gross,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
            [
                'sub_account_id' => $creditSubAccount->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => $gross,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $user);
    }

    private function firstRevenueSubAccount(BusinessUnit $unit): SubAccount
    {
        $revenueAccount = $unit->accounts()
            ->where('type', Account::TYPE_REVENUE)
            ->orderBy('id')
            ->firstOrFail();

        return $revenueAccount->subAccounts()->orderBy('id')->firstOrFail();
    }
}
