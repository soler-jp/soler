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

        $transaction = $this->registerCashSale($fiscalYear, $user, gross: 5000);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertInstanceOf(SolerationResult::class, $result);
        $this->assertSame('5,000円の売上を現金で受け取りました。', $result->summary);
        $this->assertCount(1, $result->sources);
        $this->assertTrue($result->sources->first()->is($transaction));
    }

    #[Test]
    public function 対応外の仕訳は汎用フォールバックを返す(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();

        // debit: 消耗品費 / credit: 現金 は現金売上パターンに該当しない (経費仕訳)。
        $expense = $unit->getSubAccountByName('消耗品費', '消耗品費');
        $cash = $unit->getSubAccountByName('現金', '現金');

        $transaction = app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => 'ペンを購入',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $expense->id,
                'type' => JournalEntry::TYPE_DEBIT,
                'gross_amount' => 300,
                'tax_type' => JournalEntry::TAX_TYPE_TAXABLE_PURCHASES_10,
            ],
            [
                'sub_account_id' => $cash->id,
                'type' => JournalEntry::TYPE_CREDIT,
                'gross_amount' => 300,
                'tax_type' => JournalEntry::TAX_TYPE_OUT_OF_SCOPE,
            ],
        ], $user);

        $result = app(TransactionSolerator::class)->solerate($transaction, $user);

        $this->assertStringContainsString('2025-04-01', $result->summary);
        $this->assertStringContainsString('300円', $result->summary);
        $this->assertStringContainsString('詳細は仕訳をご確認ください', $result->summary);
    }

    #[Test]
    public function actorがnullなら_authorization_exception(): void
    {
        [$user, $unit, $fiscalYear] = $this->createInitializedUser();

        $transaction = $this->registerCashSale($fiscalYear, $user, gross: 5000);

        $this->expectException(AuthorizationException::class);
        app(TransactionSolerator::class)->solerate($transaction, null);
    }

    #[Test]
    public function 他_business_unitのactorでは_authorization_exception(): void
    {
        [$owner, , $fiscalYear] = $this->createInitializedUser();
        [$other] = $this->createInitializedUser('他事業');

        $transaction = $this->registerCashSale($fiscalYear, $owner, gross: 5000);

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

    private function registerCashSale(FiscalYear $fiscalYear, User $user, int $gross): Transaction
    {
        $unit = $fiscalYear->businessUnit;
        $cash = $unit->getSubAccountByName('現金', '現金');
        $revenue = $this->firstRevenueSubAccount($unit);

        return app(TransactionRegistrar::class)->register($fiscalYear, [
            'date' => '2025-04-01',
            'description' => '現金売上',
            'created_by' => $user->id,
        ], [
            [
                'sub_account_id' => $cash->id,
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

    private function firstRevenueSubAccount(BusinessUnit $unit): SubAccount
    {
        $revenueAccount = $unit->accounts()
            ->where('type', Account::TYPE_REVENUE)
            ->orderBy('id')
            ->firstOrFail();

        return $revenueAccount->subAccounts()->orderBy('id')->firstOrFail();
    }
}
