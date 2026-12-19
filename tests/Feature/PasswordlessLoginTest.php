<?php

namespace Tests\Feature;

use App\Models\PasswordlessLoginLink;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class PasswordlessLoginTest extends TestCase
{
    use RefreshDatabase;

    public function test_a_login_link_authenticates_once(): void
    {
        $user = User::factory()->create();
        $token = Str::random(64);
        PasswordlessLoginLink::create(['user_id' => $user->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->addDay()]);

        $this->get(route('passwordless.login', ['token' => $token]))->assertRedirect(route('dashboard', absolute: false));
        $this->assertAuthenticatedAs($user);
        auth()->logout();
        $this->flushSession();
        $this->get(route('passwordless.login', ['token' => $token]))->assertRedirect(route('login'));
    }

    public function test_an_expired_login_link_is_rejected(): void
    {
        $token = Str::random(64);
        PasswordlessLoginLink::create(['user_id' => User::factory()->create()->id, 'token_hash' => hash('sha256', $token), 'expires_at' => now()->subMinute()]);

        $this->get(route('passwordless.login', ['token' => $token]))->assertRedirect(route('login'));
        $this->assertGuest();
    }
}
