<?php

namespace Tests\Feature;

use App\Models\Todo;
use App\Models\User;
use App\Services\BankAccountCreator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class PortalControllerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function 事業体未作成のユーザーはinitializeへリダイレクトされる(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('initialize'));
    }

    #[Test]
    public function 選択中事業体が未所属ならダッシュボードを拒否する(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherUnit = $otherUser->createBusinessUnitWithDefaults(['name' => '他人の事業体']);

        $user->forceFill([
            'current_business_unit_id' => $otherUnit->id,
        ])->save();

        // membership を持たない BusinessUnit は selectedBusinessUnit から見えず、
        // 「選択中の事業体がない」状態として扱われる。ダッシュボードは開けず、
        // initialize へ誘導される。
        $this->actingAs($user)
            ->get(route('dashboard'))
            ->assertRedirect(route('initialize'));
    }

    #[Test]
    public function 選択中事業体が未所属なら入出金の場所はinitializeへリダイレクトされる(): void
    {
        $user = User::factory()->create();
        $otherUser = User::factory()->create();
        $otherUnit = $otherUser->createBusinessUnitWithDefaults(['name' => '他人の事業体']);
        $otherUnit->createFiscalYear(2026, $otherUser);

        $user->forceFill([
            'current_business_unit_id' => $otherUnit->id,
        ])->save();

        $this->actingAs($user)
            ->get(route('payment-locations.index'))
            ->assertRedirect(route('initialize'));
    }

    #[Test]
    public function staleな選択中事業体membershipを失うとダッシュボードはinitializeへリダイレクトされ情報を表示しない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'stale dashboard unit']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $unit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '漏れてはいけない事業用銀行口座の登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        DB::table('business_unit_memberships')
            ->where('business_unit_id', $unit->id)
            ->where('user_id', $user->id)
            ->delete();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('initialize'));
        $response->assertDontSee('漏れてはいけない事業用銀行口座の登録');
    }

    #[Test]
    public function staleな選択中事業体membershipを失うとprivate_bank_todoもダッシュボードに表示されない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'stale private bank todo unit']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $unit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '漏れてはいけないプライベート中心の口座の登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_BANK_ACCOUNT,
            'status' => Todo::STATUS_PENDING,
        ]);

        DB::table('business_unit_memberships')
            ->where('business_unit_id', $unit->id)
            ->where('user_id', $user->id)
            ->delete();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('initialize'));
        $response->assertDontSee('漏れてはいけないプライベート中心の口座の登録');
    }

    #[Test]
    public function staleな選択中事業体membershipを失うとprivate_cash_todoもダッシュボードに表示されない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'stale private cash todo unit']);
        $fiscalYear = $unit->createFiscalYear(2026, $user);

        Todo::factory()->create([
            'business_unit_id' => $unit->id,
            'fiscal_year_id' => $fiscalYear->id,
            'title' => '漏れてはいけないプライベート現金の登録',
            'todo_type' => Todo::TODO_TYPE_WIZARD_PRIVATE_CASH,
            'status' => Todo::STATUS_PENDING,
        ]);

        DB::table('business_unit_memberships')
            ->where('business_unit_id', $unit->id)
            ->where('user_id', $user->id)
            ->delete();

        $response = $this->actingAs($user)->get(route('dashboard'));

        $response->assertRedirect(route('initialize'));
        $response->assertDontSee('漏れてはいけないプライベート現金の登録');
    }

    #[Test]
    public function staleな選択中事業体membershipを失うと入出金の場所はinitializeへリダイレクトされ情報を表示しない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'stale payment location unit']);
        $unit->createFiscalYear(2026, $user);
        app(BankAccountCreator::class)->create($unit, '漏れてはいけない事業口座', null, null, $user);

        DB::table('business_unit_memberships')
            ->where('business_unit_id', $unit->id)
            ->where('user_id', $user->id)
            ->delete();

        $response = $this->actingAs($user)->get(route('payment-locations.index'));

        $response->assertRedirect(route('initialize'));
        $response->assertDontSee('漏れてはいけない事業口座');
    }

    #[Test]
    public function initialize画面ではサイドメニューを表示しない(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('initialize'))
            ->assertOk()
            ->assertSee('初期セットアップ')
            ->assertSee('選んでくれてありがとう')
            ->assertSee('以下の3ステップで始めていきましょう')
            ->assertSee('Solerを始める')
            ->assertSee('会計の基本')
            ->assertSee(':disabled="guidePage === 1"', false)
            ->assertDontSee('Main Menu');
    }

    #[Test]
    public function helpから会計説明をいつでも読み直せる(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)
            ->get(route('help.accounting-basics'))
            ->assertOk()
            ->assertSee('個人事業主としての会計の説明')
            ->assertSee('事業のお金は、まず3つに分けます')
            ->assertSeeText('仕事のために使ったかどうかです。')
            ->assertSeeText('仕事の勉強に使ったお金は')
            ->assertSee('Help');
    }
}
