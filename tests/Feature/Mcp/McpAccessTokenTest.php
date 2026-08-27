<?php

namespace Tests\Feature\Mcp;

use App\Models\McpAccessToken;
use App\Models\User;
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

        $issued = McpAccessToken::issue($user, 'テスト用', null, null);

        $this->assertStringStartsWith(McpAccessToken::PLAIN_TEXT_PREFIX, $issued['plainTextToken']);
        $this->assertSame(hash('sha256', $issued['plainTextToken']), $issued['token']->token);
        $this->assertDatabaseMissing('mcp_access_tokens', ['token' => $issued['plainTextToken']]);
    }

    #[Test]
    public function 平文トークンから有効なトークンを検索できる(): void
    {
        $user = User::factory()->create();
        $issued = McpAccessToken::issue($user, 'テスト用', null, now()->addDay());

        $found = McpAccessToken::findUsableByPlainTextToken($issued['plainTextToken']);

        $this->assertNotNull($found);
        $this->assertTrue($found->is($issued['token']));
    }

    #[Test]
    public function 失効済みまたは期限切れのトークンは使用できない(): void
    {
        $user = User::factory()->create();

        $revoked = McpAccessToken::issue($user, '失効', null, null);
        $revoked['token']->revoke();

        $expired = McpAccessToken::issue($user, '期限切れ', null, now()->subMinute());

        $this->assertNull(McpAccessToken::findUsableByPlainTextToken($revoked['plainTextToken']));
        $this->assertNull(McpAccessToken::findUsableByPlainTextToken($expired['plainTextToken']));
    }

    #[Test]
    public function 期間スコープで参照可能な年度を制限できる(): void
    {
        $user = User::factory()->create();

        $unrestricted = McpAccessToken::issue($user, '全期間', null, null)['token'];
        $restricted = McpAccessToken::issue($user, '2025のみ', [2025], null)['token'];

        $this->assertTrue($unrestricted->allowsYear(2020));
        $this->assertTrue($restricted->allowsYear(2025));
        $this->assertFalse($restricted->allowsYear(2024));
    }
}
