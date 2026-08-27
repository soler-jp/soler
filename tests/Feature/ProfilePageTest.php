<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class ProfilePageTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function プロフィール画面が表示される(): void
    {
        $user = User::factory()->create();

        $response = $this->actingAs($user)->get(route('profile'));

        $response->assertOk()
            ->assertViewIs('profile')
            ->assertSee('MCPアクセストークン');
    }
}
