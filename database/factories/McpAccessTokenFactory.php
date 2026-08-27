<?php

namespace Database\Factories;

use App\Models\McpAccessToken;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * @extends Factory<McpAccessToken>
 */
class McpAccessTokenFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'user_id' => User::factory(),
            'name' => fake()->words(2, true),
            'token' => hash('sha256', McpAccessToken::PLAIN_TEXT_PREFIX.Str::random(48)),
            'scope_years' => null,
            'expires_at' => now()->addDay(),
            'revoked_at' => null,
            'last_used_at' => null,
        ];
    }
}
