<?php

namespace Tests\Feature\Setup;

use App\Models\User;
use App\Services\PrivateCashRegistrationService;
use DomainException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PrivateCashRegistrationServiceTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 現金名から事業主借の補助科目を登録できる(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録テスト']);

        $cashAccounts = app(PrivateCashRegistrationService::class)
            ->register($businessUnit, [
                ['label' => '普段の財布'],
                ['label' => '自宅保管の現金'],
            ], $user);

        $ownerLoanAccount = $businessUnit->getAccountByName('事業主借');

        $this->assertCount(2, $cashAccounts);
        $this->assertSame(['普段の財布', '自宅保管の現金'], array_map(
            fn ($cashAccount): string => $cashAccount->name,
            $cashAccounts,
        ));
        $this->assertDatabaseHas('sub_accounts', [
            'id' => $cashAccounts[0]->id,
            'account_id' => $ownerLoanAccount?->id,
            'name' => '普段の財布',
        ]);
        $this->assertDatabaseHas('sub_accounts', [
            'account_id' => $ownerLoanAccount?->id,
            'name' => '自宅保管の現金',
        ]);
    }

    #[Test]
    public function actorが事業体にアクセスできない場合はプライベート現金登録を拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録テスト']);

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('この事業体にプライベート現金を登録する権限がありません。');

        app(PrivateCashRegistrationService::class)
            ->register($businessUnit, [['label' => '普段の財布']], $otherUser);
    }

    #[Test]
    public function 同名のプライベート現金は重複登録できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録テスト']);
        $service = app(PrivateCashRegistrationService::class);

        $service->register($businessUnit, [['label' => '普段の財布']], $user);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('同名のプライベート現金はすでに登録されています。');

        $service->register($businessUnit, [['label' => '普段の財布']], $user);
    }

    #[Test]
    public function 同一リクエスト内で同名のプライベート現金は登録できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録テスト']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('同名のプライベート現金は同時に登録できません。');

        app(PrivateCashRegistrationService::class)->register($businessUnit, [
            ['label' => '普段の財布'],
            ['label' => '普段の財布'],
        ], $user);
    }

    #[Test]
    public function 現金名が空白のみの場合は登録を拒否する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => 'プライベート現金登録テスト']);

        $this->expectException(DomainException::class);
        $this->expectExceptionMessage('現金の名前を入力してください。');

        app(PrivateCashRegistrationService::class)
            ->register($businessUnit, [['label' => '   ']], $user);
    }
}
