<?php

namespace Database\Factories;

use App\Models\BusinessUnit;
use App\Models\BusinessUnitMembership;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<BusinessUnit>
 */
class BusinessUnitFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => $this->faker->company,
            'type' => BusinessUnit::TYPE_GENERAL,
            'responsible_user_id' => User::factory(),
        ];
    }

    public function configure(): static
    {
        return $this->afterCreating(function (BusinessUnit $businessUnit): void {
            // 責任者は必ず ROLE_MANAGER の membership を持つ、という不変条件を factory でも守る。
            $exists = BusinessUnitMembership::query()
                ->where('business_unit_id', $businessUnit->id)
                ->where('user_id', $businessUnit->responsible_user_id)
                ->exists();

            if (! $exists) {
                BusinessUnitMembership::forceCreate([
                    'business_unit_id' => $businessUnit->id,
                    'user_id' => $businessUnit->responsible_user_id,
                    'role' => BusinessUnitMembership::ROLE_MANAGER,
                ]);
            }
        });
    }
}
