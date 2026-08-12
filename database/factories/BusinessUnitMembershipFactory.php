<?php

namespace Database\Factories;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessUnitMembership>
 */
class BusinessUnitMembershipFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_unit_id' => BusinessUnit::factory(),
            'user_id' => User::factory(),
            'role' => BusinessUnitMembership::ROLE_MANAGER,
        ];
    }

    public function manager(): static
    {
        return $this->state(fn () => ['role' => BusinessUnitMembership::ROLE_MANAGER]);
    }

    public function registrar(): static
    {
        return $this->state(fn () => ['role' => BusinessUnitMembership::ROLE_REGISTRAR]);
    }

    public function viewer(): static
    {
        return $this->state(fn () => ['role' => BusinessUnitMembership::ROLE_VIEWER]);
    }
}
