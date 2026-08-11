<?php

namespace Tests\Feature\Setup;

use App\Models\BankAccount;
use App\Models\User;
use App\Services\BankAccountCreator;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BankAccountCreatorTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 銀行口座と対応する補助科目を作成できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);

        $bankAccount = app(BankAccountCreator::class)->create(
            $businessUnit,
            'ひかり青空銀行',
            'メイン口座',
            null,
            $user,
        );

        $depositAccount = $businessUnit->getAccountByName('その他の預金');

        $this->assertDatabaseHas('bank_accounts', [
            'id' => $bankAccount->id,
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_BUSINESS,
            'display_name' => 'メイン口座',
            'is_active' => true,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'id' => $bankAccount->sub_account_id,
            'account_id' => $depositAccount?->id,
            'name' => 'ひかり青空銀行',
        ]);
    }

    #[Test]
    public function actorが事業体にアクセスできない場合は作成を拒否する(): void
    {
        $owner = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $owner->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この事業体に銀行口座を登録する権限がありません。');

        app(BankAccountCreator::class)->create(
            $businessUnit,
            'ひかり青空銀行',
            null,
            null,
            $otherUser,
        );
    }

    #[Test]
    public function 同名の既存銀行口座がある場合は再利用する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);
        $creator = app(BankAccountCreator::class);

        $first = $creator->create($businessUnit, 'ひかり青空銀行', null, null, $user);
        $second = $creator->create($businessUnit, 'ひかり青空銀行', '別表示名', 5000, $user);

        $this->assertTrue($first->is($second));
        $this->assertSame(1, $businessUnit->bankAccounts()->where('name', 'ひかり青空銀行')->count());
        $this->assertSame(1, $businessUnit->subAccounts()->where('sub_accounts.name', 'ひかり青空銀行')->count());
    }

    #[Test]
    public function 既存の補助科目がある場合はそれを再利用して銀行口座を作成する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);
        $subAccount = $businessUnit->getAccountByName('その他の預金')
            ?->addCustomSubAccount('ひかり青空銀行', $user);

        $bankAccount = app(BankAccountCreator::class)->create(
            $businessUnit,
            'ひかり青空銀行',
            null,
            null,
            $user,
        );

        $this->assertSame($subAccount?->id, $bankAccount->sub_account_id);
    }

    #[Test]
    public function プライベート口座は事業主借配下に作成できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);

        $bankAccount = app(BankAccountCreator::class)->create(
            $businessUnit,
            'ひかり青空銀行(1234)',
            null,
            null,
            $user,
            BankAccount::OWNERSHIP_TYPE_PERSONAL,
        );

        $ownerLoanAccount = $businessUnit->getAccountByName('事業主借');

        $this->assertDatabaseHas('bank_accounts', [
            'id' => $bankAccount->id,
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行(1234)',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'id' => $bankAccount->sub_account_id,
            'account_id' => $ownerLoanAccount?->id,
            'name' => 'ひかり青空銀行(1234)',
        ]);
    }

    #[Test]
    public function backfill_migrationは既存の銀行口座補助科目から銀行口座を作成する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '銀行口座登録テスト']);
        $businessUnit->getAccountByName('その他の預金')
            ?->addCustomSubAccount('ひかり青空銀行', $user);

        $migration = require database_path('migrations/2026_08_11_060308_backfill_bank_accounts_from_sub_accounts.php');
        $migration->up();

        $this->assertDatabaseHas('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行',
        ]);
        $this->assertDatabaseMissing('bank_accounts', [
            'business_unit_id' => $businessUnit->id,
            'name' => 'その他の預金',
        ]);

        $migration->up();

        $this->assertSame(1, $businessUnit->bankAccounts()->where('name', 'ひかり青空銀行')->count());
    }
}
