<?php

namespace Tests\Feature;

use App\Models\User;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use InvalidArgumentException;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class FiscalYearTransactionTest extends TestCase
{
    use RefreshDatabase;

    private function createSubAccount(): array
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
            'type' => 'general',
            'is_taxable' => false,
            'is_tax_exclusive' => false,
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $account = $unit->createAccount([
            'name' => 'テスト科目',
            'type' => 'asset',
        ], $unit->responsibleUser);

        return [$user, $fiscalYear, $account->subAccounts->first()];
    }

    #[Test]
    public function 取引と仕訳を正常に登録できる()
    {
        [$user, $fiscalYear, $sub] = $this->createSubAccount();

        $transactionData = [
            'date' => '2025-06-15',
            'description' => '文房具を現金で購入',
        ];

        $journalEntriesData = [
            ['sub_account_id' => $sub->id, 'type' => 'debit',  'net_amount' => 1000],
            ['sub_account_id' => $sub->id, 'type' => 'credit', 'net_amount' => 1000],
        ];

        $transaction = $fiscalYear->registerTransaction($transactionData, $journalEntriesData, $user);

        $this->assertDatabaseHas('transactions', [
            'id' => $transaction->id,
            'fiscal_year_id' => $fiscalYear->id,
            'description' => '文房具を現金で購入',
        ]);

        $this->assertDatabaseCount('journal_entries', 2);
    }

    #[Test]
    public function 借方と貸方の金額が一致しないと例外を投げる()
    {
        $this->expectException(DomainException::class);

        [$user, $fiscalYear, $sub] = $this->createSubAccount();

        $transactionData = [
            'date' => '2025-06-15',
            'description' => 'バランスエラー',
        ];

        $journalEntriesData = [
            ['sub_account_id' => $sub->id, 'type' => 'debit',  'net_amount' => 1000],
            ['sub_account_id' => $sub->id, 'type' => 'credit', 'net_amount' => 900],
        ];

        $fiscalYear->registerTransaction($transactionData, $journalEntriesData, $user);
    }

    #[Test]
    public function 仕訳が空だと例外を投げる()
    {
        $this->expectException(InvalidArgumentException::class);

        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
            'type' => 'general',
            'is_taxable' => false,
            'is_tax_exclusive' => false,
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $transactionData = [
            'date' => '2025-06-15',
            'description' => '仕訳なし',
        ];

        $journalEntriesData = [];

        $fiscalYear->registerTransaction($transactionData, $journalEntriesData, $user);
    }

    #[Test]
    public function 不正な取引データでバリデーション例外を投げる()
    {
        $this->expectException(ValidationException::class);

        [$user, $fiscalYear, $sub] = $this->createSubAccount();

        $transactionData = [
            'date' => null,
            'description' => '',
        ];

        $journalEntriesData = [
            ['sub_account_id' => $sub->id, 'type' => 'debit',  'net_amount' => 500],
            ['sub_account_id' => $sub->id, 'type' => 'credit', 'net_amount' => 500],
        ];

        $fiscalYear->registerTransaction($transactionData, $journalEntriesData, $user);
    }

    #[Test]
    public function 不正な仕訳データでバリデーション例外を投げる()
    {
        $this->expectException(ValidationException::class);

        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults([
            'name' => 'テスト事業体',
            'type' => 'general',
            'is_taxable' => false,
            'is_tax_exclusive' => false,
        ]);
        $fiscalYear = $unit->createFiscalYear(2025, $user);

        $transactionData = [
            'date' => '2025-06-15',
            'description' => '仕訳バリデーション',
        ];

        $journalEntriesData = [
            ['sub_account_id' => null, 'type' => 'debit',  'net_amount' => 1000],
            ['sub_account_id' => null, 'type' => 'credit', 'net_amount' => 1000],
        ];

        $fiscalYear->registerTransaction($transactionData, $journalEntriesData, $user);
    }

    #[Test]
    public function fiscal_year_idが自動的に取引に設定される()
    {
        [$user, $fiscalYear, $sub] = $this->createSubAccount();

        $transactionData = [
            'date' => '2025-06-15',
            'description' => 'fiscal_year_id自動設定',
        ];

        $journalEntriesData = [
            ['sub_account_id' => $sub->id, 'type' => 'debit',  'net_amount' => 1000],
            ['sub_account_id' => $sub->id, 'type' => 'credit', 'net_amount' => 1000],
        ];

        $transaction = $fiscalYear->registerTransaction($transactionData, $journalEntriesData, $user);

        $this->assertEquals($fiscalYear->id, $transaction->fiscal_year_id);
    }

    #[Test]
    public function 仕訳が登録された取引に正しく紐づく()
    {
        [$user, $fiscalYear, $sub] = $this->createSubAccount();

        $transactionData = [
            'date' => '2025-06-15',
            'description' => '紐づき確認',
        ];

        $journalEntriesData = [
            ['sub_account_id' => $sub->id, 'type' => 'debit',  'net_amount' => 500],
            ['sub_account_id' => $sub->id, 'type' => 'credit', 'net_amount' => 500],
        ];

        $transaction = $fiscalYear->registerTransaction($transactionData, $journalEntriesData, $user);

        $this->assertCount(2, $transaction->journalEntries);
        $this->assertTrue(
            $transaction->journalEntries->every(fn ($entry) => $entry->transaction_id === $transaction->id)
        );
    }
}
