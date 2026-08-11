<?php

namespace Tests\Feature\Setup;

use App\Models\BankAccount;
use App\Models\User;
use App\Services\PrivateBankAccountRegistrationService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivateBankAccountRegistrationServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 銀行名から事業主借の補助科目を登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録テスト']);

        $bankAccounts = app(PrivateBankAccountRegistrationService::class)
            ->register($businessUnit, [
                ['label' => 'ひかり青空銀行(1234)'],
                ['label' => 'みらい星銀行(5678)'],
            ], $user);

        $ownerLoanAccount = $businessUnit->getAccountByName('事業主借');

        $this->assertCount(2, $bankAccounts);
        $this->assertSame(['ひかり青空銀行(1234)', 'みらい星銀行(5678)'], array_map(
            fn (BankAccount $bankAccount) => $bankAccount->name,
            $bankAccounts,
        ));
        $this->assertDatabaseHas('bank_accounts', [
            'id' => $bankAccounts[0]->id,
            'business_unit_id' => $businessUnit->id,
            'name' => 'ひかり青空銀行(1234)',
            'ownership_type' => BankAccount::OWNERSHIP_TYPE_PERSONAL,
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerLoanAccount?->id,
            'name' => 'ひかり青空銀行(1234)',
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerLoanAccount?->id,
            'name' => 'みらい星銀行(5678)',
        ]);
    }

    #[Test]
    public function actorが事業体にアクセスできない場合はプライベート口座登録を拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録テスト']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この事業体にプライベート口座を登録する権限がありません。');

        app(PrivateBankAccountRegistrationService::class)
            ->register($businessUnit, [['label' => 'ひかり青空銀行(1234)']], $otherUser);
    }

    #[Test]
    public function 同名の銀行口座は重複登録できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録テスト']);
        $service = app(PrivateBankAccountRegistrationService::class);

        $service->register($businessUnit, [['label' => 'ひかり青空銀行(1234)']], $user);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('同名の銀行口座はすでに登録されています。');

        $service->register($businessUnit, [['label' => 'ひかり青空銀行(1234)']], $user);
    }

    #[Test]
    public function 同一リクエスト内で同名の銀行口座は登録できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録テスト']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('同名の銀行口座は同時に登録できません。');

        app(PrivateBankAccountRegistrationService::class)->register($businessUnit, [
            ['label' => 'ひかり青空銀行(1234)'],
            ['label' => 'ひかり青空銀行(1234)'],
        ], $user);
    }

    #[Test]
    public function 銀行名が空白のみの場合は登録を拒否する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート口座登録テスト']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('銀行名を入力してください。');

        app(PrivateBankAccountRegistrationService::class)
            ->register($businessUnit, [['label' => '   ']], $user);
    }
}
