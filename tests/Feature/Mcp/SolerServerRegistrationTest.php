<?php

namespace Tests\Feature\Mcp;

use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class SolerServerRegistrationTest extends TestCase
{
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
        $response = $this->postJson('/mcp/soler', self::INITIALIZE_PAYLOAD);

        $response->assertOk()
            ->assertJsonPath('result.serverInfo.name', 'Soler');
    }
}
