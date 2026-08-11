<?php

namespace Tests\Feature\Setup;

use App\Models\JournalEntry;
use App\Models\User;
use App\Services\BankAccountCreator;
use App\Services\OpeningBalanceUpdater;
use DomainException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class OpeningBalanceUpdaterTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 複数口座を1つの期首仕訳として登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $creator = app(BankAccountCreator::class);

        $first = $creator->create($businessUnit, 'ひかり青空銀行', null, null, $user);
        $second = $creator->create($businessUnit, 'みらい星銀行', null, null, $user);

        app(OpeningBalanceUpdater::class)->update($fiscalYear, [
            ['bank_account' => $first, 'opening_balance' => 120000],
            ['bank_account' => $second, 'opening_balance' => 80000],
        ], $user);

        $capitalSubAccount = $businessUnit->getSubAccountByName('元入金', '元入金');

        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $first->sub_account_id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 120000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $second->sub_account_id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 80000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'sub_account_id' => $capitalSubAccount?->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => 200000,
        ]);
    }

    #[Test]
    public function 既存の期首仕訳がある場合は1回の改訂で銀行口座行を追加する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $creator = app(BankAccountCreator::class);

        $fiscalYear->registerOpeningEntry([
            [
                'account_name' => '現金',
                'sub_account_name' => '現金',
                'amount' => 50000,
            ],
        ], $user);

        $first = $creator->create($businessUnit, 'ひかり青空銀行', null, null, $user);
        $second = $creator->create($businessUnit, 'みらい星銀行', null, null, $user);

        app(OpeningBalanceUpdater::class)->update($fiscalYear, [
            ['bank_account' => $first, 'opening_balance' => 120000],
            ['bank_account' => $second, 'opening_balance' => 80000],
        ], $user);

        $openingEntry = $fiscalYear->transactions()
            ->where('is_opening_entry', true)
            ->where('is_active', true)
            ->firstOrFail();
        $capitalSubAccount = $businessUnit->getSubAccountByName('元入金', '元入金');
        $cashSubAccount = $businessUnit->getSubAccountByName('現金', '現金');

        $this->assertDatabaseHas('journal_entries', [
            'transaction_id' => $openingEntry->id,
            'sub_account_id' => $first->sub_account_id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 120000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'transaction_id' => $openingEntry->id,
            'sub_account_id' => $second->sub_account_id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 80000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'transaction_id' => $openingEntry->id,
            'sub_account_id' => $cashSubAccount?->id,
            'type' => JournalEntry::TYPE_DEBIT,
            'net_amount' => 50000,
        ]);
        $this->assertDatabaseHas('journal_entries', [
            'transaction_id' => $openingEntry->id,
            'sub_account_id' => $capitalSubAccount?->id,
            'type' => JournalEntry::TYPE_CREDIT,
            'net_amount' => 250000,
        ]);
    }

    #[Test]
    public function 入力配列が空の場合は拒否する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('銀行口座を1件以上入力してください。');

        app(OpeningBalanceUpdater::class)->update($fiscalYear, [], $user);
    }

    #[Test]
    public function 期首残高が0円でも銀行口座を登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);
        $fiscalYear = $businessUnit->createFiscalYear(2026, $user);
        $creator = app(BankAccountCreator::class);

        $first = $creator->create($businessUnit, 'みらい星銀行', null, null, $user);
        $second = $creator->create($businessUnit, '地方信用金庫', null, null, $user);

        app(OpeningBalanceUpdater::class)->update($fiscalYear, [
            ['bank_account' => $first, 'opening_balance' => 0],
            ['bank_account' => $second, 'opening_balance' => 0],
        ], $user);

        $this->assertDatabaseHas('bank_accounts', [
            'id' => $first->id,
            'business_unit_id' => $businessUnit->id,
            'name' => 'みらい星銀行',
        ]);
        $this->assertDatabaseHas('bank_accounts', [
            'id' => $second->id,
            'business_unit_id' => $businessUnit->id,
            'name' => '地方信用金庫',
        ]);
        $this->assertDatabaseMissing('journal_entries', [
            'sub_account_id' => $first->sub_account_id,
        ]);
        $this->assertDatabaseMissing('journal_entries', [
            'sub_account_id' => $second->sub_account_id,
        ]);
    }
}
