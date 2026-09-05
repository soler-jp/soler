<?php

namespace Database\Factories;

use App\Models\BusinessUnit;
use App\Models\Counterparty;
use App\Models\Project;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Project>
 */
class ProjectFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'business_unit_id' => BusinessUnit::factory(),
            'counterparty_id' => Counterparty::factory(),
            'name' => fake()->unique()->sentence(3),
            'notes' => null,
        ];
    }
}
