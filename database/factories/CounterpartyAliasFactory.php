<?php

namespace Database\Factories;

use App\Models\Counterparty;
use App\Models\CounterpartyAlias;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<CounterpartyAlias>
 */
class CounterpartyAliasFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // counterparty_id と business_unit_id が別 BU にならないよう、
        // counterparty の business_unit_id を継承する。
        return [
            'counterparty_id' => Counterparty::factory(),
            'business_unit_id' => function (array $attributes) {
                return Counterparty::query()->whereKey($attributes['counterparty_id'])->value('business_unit_id');
            },
            'source' => CounterpartyAlias::SOURCE_MANUAL,
            'normalized_key' => strtoupper($this->faker->unique()->bothify('MERCHANT-####')),
            'raw_pattern' => $this->faker->optional()->sentence(3),
            'created_by' => null,
        ];
    }
}
