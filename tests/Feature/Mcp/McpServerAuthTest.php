<?php

namespace Tests\Feature\Mcp;

use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class McpServerAuthTest extends TestCase
{
    use RefreshDatabase;

    private const INITIALIZE_PAYLOAD = [
        'jsonrpc' => '2.0',
        'id' => 1,
        'method' => 'initialize',
        'params' => [
            'protocolVersion' => '2025-03-26',
            'capabilities' => [],
            'clientInfo' => ['name' => 'test', 'version' => '1.0'],
        ],
    ];

    #[Test]
    public function トークンなしのリクエストは拒否される(): void
    {
        $response = $this->postJson('/mcp/soler', self::INITIALIZE_PAYLOAD);

        $response->assertStatus(401);
        $this->assertStringContainsString('Bearer realm="mcp"', (string) $response->headers->get('WWW-Authenticate'));
    }

    #[Test]
    public function 無効なトークンのリクエストは拒否される(): void
    {
        $response = $this->postJson('/mcp/soler', self::INITIALIZE_PAYLOAD, [
            'Authorization' => 'Bearer soler_mcp_invalid',
        ]);

        $response->assertStatus(401);
        $this->assertStringContainsString('Bearer realm="mcp"', (string) $response->headers->get('WWW-Authenticate'));
    }

    #[Test]
    public function 有効なトークンでアクセスでき最終使用日時が記録される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '認証テスト事業体']);
        $issued = McpAccessToken::issue($user, $unit, 'テスト用', null, now()->addDay());

        $this->postJson('/mcp/soler', self::INITIALIZE_PAYLOAD, [
            'Authorization' => 'Bearer '.$issued['plainTextToken'],
        ])->assertOk();

        $this->assertNotNull($issued['token']->fresh()->last_used_at);
    }

    #[Test]
    public function 失効させたトークンではアクセスできない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '失効テスト事業体']);
        $issued = McpAccessToken::issue($user, $unit, 'テスト用', null, null);
        $issued['token']->revoke();

        $response = $this->postJson('/mcp/soler', self::INITIALIZE_PAYLOAD, [
            'Authorization' => 'Bearer '.$issued['plainTextToken'],
        ]);

        $response->assertStatus(401);
        $this->assertStringContainsString('Bearer realm="mcp"', (string) $response->headers->get('WWW-Authenticate'));
    }
}
