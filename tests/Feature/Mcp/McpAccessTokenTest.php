<?php

namespace Tests\Feature\Mcp;

use App\Models\BusinessUnit;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class McpAccessTokenTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function トークンを発行すると平文が返りdbにはハッシュのみ保存される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '発行対象事業体']);

        $issued = McpAccessToken::issue($user, $unit, 'テスト用', null, null);

        $this->assertStringStartsWith(McpAccessToken::PLAIN_TEXT_PREFIX, $issued['plainTextToken']);
        $this->assertSame(hash('sha256', $issued['plainTextToken']), $issued['token']->token);
        $this->assertSame($unit->id, $issued['token']->business_unit_id);
        $this->assertDatabaseMissing('mcp_access_tokens', ['token' => $issued['plainTextToken']]);
    }

    #[Test]
    public function 平文トークンから有効なトークンを検索できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '検索対象事業体']);
        $issued = McpAccessToken::issue($user, $unit, 'テスト用', null, now()->addDay());

        $found = McpAccessToken::findUsableByPlainTextToken($issued['plainTextToken']);

        $this->assertNotNull($found);
        $this->assertTrue($found->is($issued['token']));
        $this->assertTrue($found->businessUnit?->is($unit));
    }

    #[Test]
    public function 失効済みまたは期限切れのトークンは使用できない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '期限検証事業体']);

        $revoked = McpAccessToken::issue($user, $unit, '失効', null, null);
        $revoked['token']->revoke();

        $expired = McpAccessToken::issue($user, $unit, '期限切れ', null, now()->subMinute());

        $this->assertNull(McpAccessToken::findUsableByPlainTextToken($revoked['plainTextToken']));
        $this->assertNull(McpAccessToken::findUsableByPlainTextToken($expired['plainTextToken']));
    }

    #[Test]
    public function 期間スコープで参照可能な年度を制限できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '年度スコープ事業体']);

        $unrestricted = McpAccessToken::issue($user, $unit, '全期間', null, null)['token'];
        $restricted = McpAccessToken::issue($user, $unit, '2025のみ', [2025], null)['token'];

        $this->assertTrue($unrestricted->allowsYear(2020));
        $this->assertTrue($restricted->allowsYear(2025));
        $this->assertFalse($restricted->allowsYear(2024));
    }

    #[Test]
    public function 所属していない事業体のトークンは発行できない(): void
    {
        $user = User::factory()->create();
        $otherUnit = BusinessUnit::factory()->create();

        $this->expectException(AuthorizationException::class);
        $this->expectExceptionMessage('所属していない事業体のアクセストークンは発行できません。');

        McpAccessToken::issue($user, $otherUnit, '不正', null, null);
    }
}
