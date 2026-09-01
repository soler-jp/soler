<?php

namespace Tests\Feature\Livewire\Profile;

use App\Livewire\Profile\McpAccessTokenManager;
use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Livewire\Livewire;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class McpAccessTokenManagerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function トークンを発行でき平文は一度だけ表示される(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'MCPテスト事業']);
        $unit->createFiscalYear(2025, $user);
        $unit->createFiscalYear(2027, $user);
        $this->actingAs($user);

        $expiresAt = now()->addMonth()->toDateString();

        Livewire::test(McpAccessTokenManager::class)
            ->set('tokenName', 'Claude Desktop')
            ->set('expiresAt', $expiresAt)
            ->set('scopeYears', ['2025'])
            ->call('issueToken')
            ->assertSee(__('mcp.tokens.messages.issued'))
            ->assertSet('tokenName', '')
            ->assertSet('expiresAt', '')
            ->assertSet('scopeYears', [])
            ->assertSet('plainTextToken', fn (?string $token): bool => is_string($token) && str_starts_with($token, McpAccessToken::PLAIN_TEXT_PREFIX));

        $token = $user->fresh()->mcpAccessTokens()->sole();

        $this->assertNotSame('', $token->token);
        $this->assertSame('Claude Desktop', $token->name);
        $this->assertSame($unit->id, $token->business_unit_id);
        $this->assertSame([2025], $token->scope_years);
        $this->assertSame($expiresAt.' 23:59:59', $token->expires_at?->format('Y-m-d H:i:s'));
    }

    #[Test]
    public function 選択中の事業体にない年度はスコープに指定できない(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'MCPテスト事業']);
        $unit->createFiscalYear(2025, $user);
        $this->actingAs($user);

        Livewire::test(McpAccessTokenManager::class)
            ->set('tokenName', 'Claude Desktop')
            ->set('scopeYears', ['2030'])
            ->call('issueToken')
            ->assertHasErrors(['scopeYears.0']);
    }

    #[Test]
    public function 事業体が未選択なら年度スコープ未選択の案内を表示する(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(McpAccessTokenManager::class)
            ->assertSee(__('mcp.tokens.selected_business_unit_warning'))
            ->assertSee(__('mcp.tokens.issue.no_business_unit_selected'))
            ->assertDontSee(__('mcp.tokens.issue.no_fiscal_years'));
    }

    #[Test]
    public function 事業体が未選択ならトークンを発行できない(): void
    {
        $user = User::factory()->create();
        $this->actingAs($user);

        Livewire::test(McpAccessTokenManager::class)
            ->set('tokenName', 'Claude Desktop')
            ->call('issueToken')
            ->assertHasErrors(['businessUnit'])
            ->assertSee(__('mcp.tokens.validation.business_unit_required'));

        $this->assertDatabaseCount('mcp_access_tokens', 0);
    }

    #[Test]
    public function 事業体はあるが年度がなければ年度未作成の案内を表示する(): void
    {
        $user = User::factory()->create();
        $user->createBusinessUnitWithDefaults(['name' => 'MCPテスト事業']);
        $this->actingAs($user);

        Livewire::test(McpAccessTokenManager::class)
            ->assertDontSee(__('mcp.tokens.selected_business_unit_warning'))
            ->assertSee(__('mcp.tokens.issue.no_fiscal_years'));
    }

    #[Test]
    public function トークンを失効できる(): void
    {
        $user = User::factory()->create();
        $unit = $user->createBusinessUnitWithDefaults(['name' => 'MCPテスト事業']);
        $this->actingAs($user);

        $issued = McpAccessToken::issue($user, $unit, 'Claude Desktop', [2025], now()->addDay());
        $token = $issued['token'];

        Livewire::test(McpAccessTokenManager::class)
            ->call('revokeToken', $token->id)
            ->assertSee(__('mcp.tokens.messages.revoked'));

        $this->assertNotNull($token->fresh()->revoked_at);
    }
}
