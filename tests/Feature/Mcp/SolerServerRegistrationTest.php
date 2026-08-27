<?php

namespace Tests\Feature\Mcp;

use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SolerServerRegistrationTest extends TestCase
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
    public function mcpサーバーの初期化エンドポイントが公開されている(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => '接続確認事業体']);
        $issued = McpAccessToken::issue($user, $unit, '接続確認用', null, now()->addDay());

        $response = $this->postJson('/mcp/soler', self::INITIALIZE_PAYLOAD, [
            'Authorization' => 'Bearer '.$issued['plainTextToken'],
        ]);

        $response->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'Soler');
    }
}
