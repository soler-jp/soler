<?php

namespace Tests\Unit;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitMembership;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class BusinessUnitMembershipTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function factoryは責任者に管理者ロールのmembershipを自動作成する(): void
    {
        $user = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $user->id]);

        $this->assertSame($user->id, $businessUnit->responsible_user_id);

        $membership = $businessUnit->membershipFor($user);

        $this->assertNotNull($membership);
        $this->assertSame(BusinessUnitMembership::ROLE_MANAGER, $membership->role);
        $this->assertTrue($businessUnit->hasMember($user));
    }

    #[Test]
    public function create_business_unit_with_defaultsは責任者に管理者ロールのmembershipを作成する(): void
    {
        $user = User::factory()->create();
        $businessUnit = $user->createBusinessUnitWithDefaults(['name' => '事業所A']);

        $this->assertSame($user->id, $businessUnit->responsible_user_id);
        $this->assertSame(BusinessUnitMembership::ROLE_MANAGER, $businessUnit->membershipFor($user)->role);
    }

    #[Test]
    public function can_accessはmembershipの有無で判定する(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        $this->assertTrue($businessUnit->canAccess($owner));
        $this->assertFalse($businessUnit->canAccess($other));
    }

    #[Test]
    public function 一人のユーザーが複数の事業所に所属できる(): void
    {
        $user = User::factory()->create();

        $bu1 = BusinessUnit::factory()->create(['responsible_user_id' => $user->id]);
        $bu2 = BusinessUnit::factory()->create(['responsible_user_id' => $user->id]);

        $ids = $user->businessUnits()->pluck('business_units.id')->all();

        $this->assertContains($bu1->id, $ids);
        $this->assertContains($bu2->id, $ids);
    }

    #[Test]
    public function 一つの事業所に複数ユーザーが所属できる(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        BusinessUnitMembership::forceCreate([
            'business_unit_id' => $businessUnit->id,
            'user_id' => $other->id,
            'role' => BusinessUnitMembership::ROLE_REGISTRAR,
        ]);

        $this->assertTrue($businessUnit->hasMember($owner));
        $this->assertTrue($businessUnit->hasMember($other));
        $this->assertCount(2, $businessUnit->memberships);
    }

    #[Test]
    public function 同一事業所と同一ユーザーの二重attachはできない(): void
    {
        $user = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $user->id]);

        $this->expectException(QueryException::class);

        BusinessUnitMembership::forceCreate([
            'business_unit_id' => $businessUnit->id,
            'user_id' => $user->id,
            'role' => BusinessUnitMembership::ROLE_VIEWER,
        ]);
    }

    #[Test]
    public function 所属していない事業所はset_selected_business_unitで選択できない(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        $this->expectException(\InvalidArgumentException::class);
        $other->setSelectedBusinessUnit($businessUnit);
    }

    #[Test]
    public function membershipがあればset_selected_business_unitで選択できる(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        BusinessUnitMembership::forceCreate([
            'business_unit_id' => $businessUnit->id,
            'user_id' => $other->id,
            'role' => BusinessUnitMembership::ROLE_VIEWER,
        ]);

        $other->setSelectedBusinessUnit($businessUnit);

        $this->assertSame($businessUnit->id, $other->refresh()->current_business_unit_id);
    }

    #[Test]
    public function 責任者はmass_assignmentで書き換わらない(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();

        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        $businessUnit->fill(['responsible_user_id' => $other->id, 'name' => '変更後'])->save();

        $this->assertSame($owner->id, $businessUnit->fresh()->responsible_user_id);
        $this->assertSame('変更後', $businessUnit->fresh()->name);
    }

    #[Test]
    public function membershipのroleはmass_assignmentで書き換わらない(): void
    {
        $user = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $user->id]);

        $membership = $businessUnit->membershipFor($user);

        $membership->fill(['role' => BusinessUnitMembership::ROLE_VIEWER])->save();

        $this->assertSame(
            BusinessUnitMembership::ROLE_MANAGER,
            $membership->fresh()->role,
        );
    }

    #[Test]
    public function 責任者のmembershipは削除できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $user->id]);

        $membership = $businessUnit->membershipFor($user);

        $this->expectException(\DomainException::class);
        $membership->delete();
    }

    #[Test]
    public function 責任者のmembershipはmanager以外に降格できない(): void
    {
        $user = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $user->id]);

        $membership = $businessUnit->membershipFor($user);
        $membership->role = BusinessUnitMembership::ROLE_VIEWER;

        $this->expectException(\DomainException::class);
        $membership->save();
    }

    #[Test]
    public function 非責任者のmembershipは削除できる(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        $membership = BusinessUnitMembership::forceCreate([
            'business_unit_id' => $businessUnit->id,
            'user_id' => $other->id,
            'role' => BusinessUnitMembership::ROLE_REGISTRAR,
        ]);

        $membership->delete();

        $this->assertFalse($businessUnit->hasMember($other));
    }

    #[Test]
    public function 非責任者のmembership削除で該当ユーザーのcurrent_business_unit_idもクリアされる(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        $membership = BusinessUnitMembership::forceCreate([
            'business_unit_id' => $businessUnit->id,
            'user_id' => $other->id,
            'role' => BusinessUnitMembership::ROLE_VIEWER,
        ]);
        $other->setSelectedBusinessUnit($businessUnit);
        $this->assertSame($businessUnit->id, $other->fresh()->current_business_unit_id);

        $membership->delete();

        $this->assertNull($other->fresh()->current_business_unit_id);
    }

    #[Test]
    public function 所属を失った状態ではselected_business_unitはnullを返す(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        $membership = BusinessUnitMembership::forceCreate([
            'business_unit_id' => $businessUnit->id,
            'user_id' => $other->id,
            'role' => BusinessUnitMembership::ROLE_VIEWER,
        ]);
        $other->setSelectedBusinessUnit($businessUnit);

        // membership を無理やり剥がす（削除フックが current_business_unit_id を掃除する経路を回避）
        DB::table('business_unit_memberships')
            ->where('id', $membership->id)
            ->delete();

        $other = $other->fresh();

        $this->assertSame($businessUnit->id, $other->current_business_unit_id);
        $this->assertNull($other->selectedBusinessUnit);
    }

    #[Test]
    public function 所属を失った状態ではselected_business_unit_or_failが例外を投げる(): void
    {
        $owner = User::factory()->create();
        $other = User::factory()->create();
        $businessUnit = BusinessUnit::factory()->create(['responsible_user_id' => $owner->id]);

        $membership = BusinessUnitMembership::forceCreate([
            'business_unit_id' => $businessUnit->id,
            'user_id' => $other->id,
            'role' => BusinessUnitMembership::ROLE_VIEWER,
        ]);
        $other->setSelectedBusinessUnit($businessUnit);

        DB::table('business_unit_memberships')
            ->where('id', $membership->id)
            ->delete();

        $other = $other->fresh();

        $this->expectException(AuthorizationException::class);
        $other->selectedBusinessUnitOrFail();
    }

    #[Test]
    public function role判定ヘルパが正しく動作する(): void
    {
        $manager = new BusinessUnitMembership(['business_unit_id' => 1, 'user_id' => 1]);
        $manager->role = BusinessUnitMembership::ROLE_MANAGER;

        $registrar = new BusinessUnitMembership(['business_unit_id' => 1, 'user_id' => 2]);
        $registrar->role = BusinessUnitMembership::ROLE_REGISTRAR;

        $viewer = new BusinessUnitMembership(['business_unit_id' => 1, 'user_id' => 3]);
        $viewer->role = BusinessUnitMembership::ROLE_VIEWER;

        $this->assertTrue($manager->isManager());
        $this->assertTrue($manager->canRegister());
        $this->assertTrue($manager->canManageMembers());

        $this->assertFalse($registrar->isManager());
        $this->assertTrue($registrar->canRegister());
        $this->assertFalse($registrar->canManageMembers());

        $this->assertFalse($viewer->isManager());
        $this->assertFalse($viewer->canRegister());
        $this->assertFalse($viewer->canManageMembers());
    }
}
